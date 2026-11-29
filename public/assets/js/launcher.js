(function () {
  'use strict';

  var STORAGE_KEY = 'ghca_recent_apps';
  var MAX_STORED = 8;
  var MAX_SHOWN = 4;

  var grid = document.getElementById('app-grid');
  var input = document.getElementById('app-search');
  var recentSection = document.getElementById('recent');
  var recentList = document.getElementById('recent-list');
  var greeting = document.getElementById('greeting');
  var greetingSub = document.getElementById('greeting-sub');

  // --- Greeting (uses the visitor's own clock) ---------------------------------
  if (greeting) {
    var hour = new Date().getHours();
    greeting.textContent = hour < 12 ? 'Good morning' : hour < 18 ? 'Good afternoon' : 'Good evening';
  }

  if (!grid) {
    return;
  }

  var tiles = Array.prototype.slice.call(grid.querySelectorAll('.app-tile'));

  // --- Recently used (stored only in this browser) -----------------------------
  function load() {
    try {
      var data = JSON.parse(window.localStorage.getItem(STORAGE_KEY) || '[]');
      return Array.isArray(data) ? data.filter(function (e) {
        return e && typeof e.id === 'string' && typeof e.t === 'number';
      }) : [];
    } catch (err) {
      return [];
    }
  }

  function save(entries) {
    try {
      window.localStorage.setItem(STORAGE_KEY, JSON.stringify(entries.slice(0, MAX_STORED)));
    } catch (err) {
      /* storage unavailable (private mode etc.): recently used simply won't persist */
    }
  }

  function record(id) {
    var entries = load().filter(function (e) { return e.id !== id; });
    entries.unshift({ id: id, t: Date.now() });
    save(entries);
    renderRecent();
  }

  function when(ts) {
    var d = new Date(ts);
    var today = new Date();
    var startToday = new Date(today.getFullYear(), today.getMonth(), today.getDate()).getTime();
    var day = 24 * 60 * 60 * 1000;
    if (ts >= startToday) {
      return 'Today, ' + d.toLocaleTimeString('en-AU', { hour: 'numeric', minute: '2-digit' });
    }
    if (ts >= startToday - day) {
      return 'Yesterday';
    }
    if (ts >= startToday - 6 * day) {
      return d.toLocaleDateString('en-AU', { weekday: 'long' });
    }
    return d.toLocaleDateString('en-AU', { day: 'numeric', month: 'short' });
  }

  function tileById(id) {
    for (var i = 0; i < tiles.length; i++) {
      if (tiles[i].getAttribute('data-id') === id) {
        return tiles[i];
      }
    }
    return null;
  }

  function buildCard(tile, ts) {
    var card = document.createElement('a');
    card.className = 'recent-card';
    card.href = tile.getAttribute('href');
    card.setAttribute('data-id', tile.getAttribute('data-id'));
    if (tile.getAttribute('target')) {
      card.target = tile.getAttribute('target');
      card.rel = tile.getAttribute('rel') || 'noopener noreferrer';
    }

    var icon = document.createElement('span');
    icon.className = 'recent-card__icon';
    var src = tile.querySelector('.app-tile__icon');
    if (src) {
      icon.appendChild(src.firstElementChild.cloneNode(true));
    }

    var text = document.createElement('span');
    text.className = 'recent-card__text';
    var name = document.createElement('span');
    name.className = 'recent-card__name';
    name.textContent = tile.querySelector('.app-tile__name').textContent;
    var time = document.createElement('span');
    time.className = 'recent-card__when';
    time.textContent = when(ts);
    text.appendChild(name);
    text.appendChild(time);

    card.appendChild(icon);
    card.appendChild(text);
    return card;
  }

  function renderRecent() {
    if (!recentSection || !recentList) {
      return;
    }
    while (recentList.firstChild) {
      recentList.removeChild(recentList.firstChild);
    }

    var shown = 0;
    load().forEach(function (entry) {
      if (shown >= MAX_SHOWN) {
        return;
      }
      var tile = tileById(entry.id);
      // Skip apps that were deleted/hidden since, and ones that are not live yet.
      if (!tile || tile.getAttribute('data-tag') === 'coming_soon') {
        return;
      }
      recentList.appendChild(buildCard(tile, entry.t));
      shown++;
    });

    recentSection.hidden = shown === 0 || (input && input.value.trim() !== '');
    if (greetingSub) {
      greetingSub.textContent = shown > 0
        ? 'Pick up where you left off, or find something new.'
        : 'Select an application to get started.';
    }
  }

  // Record a launch from either the grid or the recent cards.
  document.addEventListener('click', function (event) {
    var link = event.target.closest ? event.target.closest('.app-tile, .recent-card') : null;
    if (!link || link.getAttribute('data-tag') === 'coming_soon') {
      return;
    }
    var id = link.getAttribute('data-id');
    if (id) {
      record(id);
    }
  });

  // --- Search ------------------------------------------------------------------
  if (input) {
    input.addEventListener('input', function () {
      var query = input.value.trim().toLowerCase();
      tiles.forEach(function (tile) {
        var name = tile.getAttribute('data-name') || '';
        tile.style.display = name.indexOf(query) === -1 ? 'none' : '';
      });
      renderRecent();
    });
  }

  renderRecent();
})();
