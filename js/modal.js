(function() {
  'use strict';

  var BOOT        = window.PEDRA_AI_BOOT  || {};
  var ajaxUrl     = BOOT.ajax_url         || 'plugins/pedra_ai/ajax.php';
  var token       = BOOT.token            || '';
  var serverReady = !!BOOT.server_configured;
  var i18n        = BOOT.i18n            || {};
  var videoI18n   = BOOT.video_i18n      || {};
  var styleLabels = BOOT.style_labels    || {};
  var roomLabels  = BOOT.room_labels     || {};

  var PER_PHOTO_OPS = ['furnish', 'renovation', 'edit_via_prompt', 'blur'];
  var STYLE_OPTS = ['Modern','Minimalist','Scandinavian','Industrial','Bohemian','Mid-century modern',
                    'Traditional','Mediterranean','Coastal','Rustic','Farmhouse','Contemporary'];
  var ROOM_OPTS  = ['Living room','Dining + Living room','Bedroom','Dining room',
                    'Terrace','Entrance','Office','Bathroom'];
  var currentSelectionIds = [];
  var VIDEO_EFFECTS = ['zoom-in', 'zoom-out', 'static', 'transition'];

  function getIds() {
    if (window.PhotoSelection && window.PhotoSelection.getIds) return window.PhotoSelection.getIds();
    return [];
  }

  function deselectAll() {
    if (window.PhotoSelection && window.PhotoSelection.clear) window.PhotoSelection.clear();
  }

  function selectedItems() {
    if (window.PhotoSelection && window.PhotoSelection.getItems) return window.PhotoSelection.getItems();
    return getIds().map(function(id) { return {id: id, name: '#' + id, thumb: ''}; });
  }

  function selectedNames() {
    var names = {};
    selectedItems().forEach(function(item) { names[item.id] = item.name || ('#' + item.id); });
    return names;
  }

  function selectedThumbs() {
    var thumbs = {};
    selectedItems().forEach(function(item) { thumbs[item.id] = item.thumb || ''; });
    return thumbs;
  }

  // ── Photo processing modal ──────────────────────────────────────────

  window.PedraAI = window.PedraAI || {};

  window.PedraAI.openSelection = function(ids) {
    ids = (ids && ids.length) ? ids : getIds();
    currentSelectionIds = ids.slice();
    var n = ids.length;
    if (!n) return;
    var modal = document.getElementById('pedra-ai-modal');
    if (!modal) return;
    var subtitle = document.getElementById('pedra-modal-subtitle');
    if (subtitle) subtitle.textContent = (i18n[n > 1 ? 'photosSelected' : 'photoSelected'] || '').replace('%d', n);
    document.getElementById('pedra-status').textContent = '';
    document.getElementById('pedra-status').className   = 'pedra-modal-status';
    document.getElementById('pedra-run-btn').disabled   = false;
    modal.classList.add('open');
    pedraUpdateFields(ids);
  };

  window.PedraAI.close = function() {
    var modal = document.getElementById('pedra-ai-modal');
    if (modal) modal.classList.remove('open');
  };

  function pedraUpdateFields(ids) {
    ids = ids || currentSelectionIds;
    var op       = document.getElementById('pedra-op').value;
    var multi    = ids.length > 1;
    var needPP   = multi && PER_PHOTO_OPS.indexOf(op) !== -1;
    var renoEl   = document.getElementById('pedra-reno-furnish');
    var renoFurn = renoEl && renoEl.checked;

    var showStyle      = op === 'furnish' || op === 'renovation';
    var showRoomType   = op === 'furnish' || (op === 'renovation' && renoFurn);
    var showCreativity = op === 'furnish' || op === 'renovation';
    var showWindows    = op === 'renovation';
    var showRenoFurn   = op === 'renovation';
    var showPreserve   = op === 'enhance' || op === 'enhance_and_correct_perspective';
    var showBlur       = op === 'blur';
    var showPrompt     = op === 'edit_via_prompt';

    document.getElementById('pedra-style-row').style.display        = (!needPP && showStyle)    ? '' : 'none';
    document.getElementById('pedra-roomtype-row').style.display     = (!needPP && showRoomType) ? '' : 'none';
    document.getElementById('pedra-creativity-row').style.display   = showCreativity            ? '' : 'none';
    document.getElementById('pedra-windows-row').style.display      = showWindows               ? '' : 'none';
    document.getElementById('pedra-reno-furnish-row').style.display = showRenoFurn              ? '' : 'none';
    document.getElementById('pedra-preserve-row').style.display     = showPreserve              ? '' : 'none';
    document.getElementById('pedra-blur-row').style.display         = (!needPP && showBlur)     ? '' : 'none';
    document.getElementById('pedra-prompt-row').style.display       = (!needPP && showPrompt)   ? '' : 'none';

    document.getElementById('pedra-per-photo-wrap').style.display = needPP ? '' : 'none';

    if (needPP) {
      var showAllStyle = op === 'furnish' || op === 'renovation';
      var showAllRoom  = op === 'furnish';
      var showAllText  = op === 'edit_via_prompt' || op === 'blur';
      document.getElementById('pedra-all-style').style.display    = showAllStyle ? '' : 'none';
      document.getElementById('pedra-all-roomtype').style.display = showAllRoom  ? '' : 'none';
      document.getElementById('pedra-all-text').style.display     = showAllText  ? '' : 'none';
      if (op === 'edit_via_prompt') document.getElementById('pedra-all-text').placeholder = i18n.promptPlaceholder || '';
      if (op === 'blur')            document.getElementById('pedra-all-text').placeholder = i18n.blurPlaceholder  || '';
      pedraRenderPhotoRows(op, ids);
    }
  }

  function pedraRenderPhotoRows(op, ids) {
    var container = document.getElementById('pedra-photo-rows');
    var names     = selectedNames();
    var styleHtml = STYLE_OPTS.map(function(s) {
      return '<option value="' + s + '">' + (styleLabels[s] || s) + '</option>';
    }).join('');
    var roomHtml  = ROOM_OPTS.map(function(r) {
      return '<option value="' + r + '">' + (roomLabels[r] || r) + '</option>';
    }).join('');

    var html      = '';
    var hasFurnish = op === 'furnish';
    var hasStyle   = op === 'furnish' || op === 'renovation';
    ids.forEach(function(id) {
      var name = names[id] || ('#' + id);
      var safe = name.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/"/g,'&quot;');
      html += '<div class="pedra-photo-row pedra-row-' + (hasStyle ? 'style' : 'text') + '" data-id="' + id + '">';
      html += '<span class="pedra-row-name" title="' + safe + '">' + safe + '</span>';
      if (hasStyle)   html += '<select class="pedra-row-style">'   + styleHtml + '</select>';
      if (hasFurnish) html += '<select class="pedra-row-roomtype">' + roomHtml  + '</select>';
      if (op === 'edit_via_prompt') html += '<input type="text" class="pedra-row-prompt" placeholder="' + (i18n.promptPlaceholderEsc || '') + '">';
      if (op === 'blur')            html += '<input type="text" class="pedra-row-blur"   placeholder="' + (i18n.blurPlaceholderEsc   || '') + '">';
      html += '</div>';
    });
    container.innerHTML = html;
  }

  function pedraApplyToAll() {
    var allStyle    = document.getElementById('pedra-all-style').value;
    var allRoomType = document.getElementById('pedra-all-roomtype').value;
    var allText     = document.getElementById('pedra-all-text').value;
    document.querySelectorAll('#pedra-photo-rows .pedra-photo-row').forEach(function(row) {
      var s = row.querySelector('.pedra-row-style');    if (s) s.value = allStyle;
      var r = row.querySelector('.pedra-row-roomtype'); if (r) r.value = allRoomType;
      var p = row.querySelector('.pedra-row-prompt');   if (p) p.value = allText;
      var b = row.querySelector('.pedra-row-blur');     if (b) b.value = allText;
    });
  }

  function pedraRun() {
    var ids = currentSelectionIds;
    if (!ids.length) return;
    var btn      = document.getElementById('pedra-run-btn');
    var status   = document.getElementById('pedra-status');
    var op       = document.getElementById('pedra-op').value;
    var saveMode = (document.querySelector('input[name="pedra-save"]:checked') || {value:'new'}).value;
    var multi    = ids.length > 1;
    var isPerPhoto = multi && PER_PHOTO_OPS.indexOf(op) !== -1;

    btn.disabled       = true;
    status.className   = 'pedra-modal-status pedra-modal-run';
    status.textContent = '⚡ ' + (i18n.sending || '').replace('%d', ids.length);

    var val = function(id) { var el = document.getElementById(id); return el ? el.value : ''; };
    var chk = function(id) { var el = document.getElementById(id); return el && el.checked ? '1' : ''; };

    var params = new URLSearchParams({
      pwg_token:                 token,
      pedra_ai_op:               op,
      pedra_ai_save_mode:        saveMode,
      pedra_ai_creativity:       val('pedra-creativity'),
      pedra_ai_preserve_windows: chk('pedra-preserve-windows'),
      pedra_ai_reno_furnish:     chk('pedra-reno-furnish'),
      pedra_ai_preserve_framing: chk('pedra-preserve-framing'),
    });

    if (isPerPhoto) {
      document.querySelectorAll('#pedra-photo-rows .pedra-photo-row').forEach(function(row) {
        var id = row.dataset.id;
        var s  = row.querySelector('.pedra-row-style');    if (s) params.append('pedra_ai_style[' + id + ']', s.value);
        var r  = row.querySelector('.pedra-row-roomtype'); if (r) params.append('pedra_ai_room_type[' + id + ']', r.value);
        var p  = row.querySelector('.pedra-row-prompt');   if (p) params.append('pedra_ai_prompt[' + id + ']', p.value);
        var b  = row.querySelector('.pedra-row-blur');     if (b) params.append('pedra_ai_objects_to_blur[' + id + ']', b.value);
      });
      if (op === 'renovation' && chk('pedra-reno-furnish')) {
        params.append('pedra_ai_room_type', val('pedra-roomtype'));
      }
    } else {
      params.append('pedra_ai_style',          val('pedra-style'));
      params.append('pedra_ai_room_type',       val('pedra-roomtype'));
      params.append('pedra_ai_prompt',          val('pedra-prompt'));
      params.append('pedra_ai_objects_to_blur', val('pedra-blur-objects'));
    }
    ids.forEach(function(id) { params.append('image_ids[]', id); });

    fetch(ajaxUrl, {
      method:  'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded'},
      body:    params.toString(),
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
      if (data.stat === 'ok') {
        status.className   = 'pedra-modal-status pedra-modal-ok';
        status.textContent = '✓ ' + ((data.infos && data.infos[0]) ? data.infos[0] : (i18n.done || ''));
        deselectAll();
        setTimeout(window.PedraAI.close, 4000);
      } else {
        status.className   = 'pedra-modal-status pedra-modal-err';
        status.textContent = '✗ ' + ((data.errors && data.errors[0]) ? data.errors[0] : (data.message || 'Error.'));
        btn.disabled = false;
      }
    })
    .catch(function(e) {
      status.className   = 'pedra-modal-status pedra-modal-err';
      status.textContent = '✗ ' + (i18n.networkError || '') + e.message;
      btn.disabled = false;
    });
  }

  // ── Video modal ─────────────────────────────────────────────────────

  var _videoDragSrc = null;

  function videoBuildRows(ids) {
    var names  = selectedNames();
    var thumbs = selectedThumbs();

    var effectOpts = VIDEO_EFFECTS.map(function(e) {
      return '<option value="' + e + '">' + e + '</option>';
    }).join('');

    var html = '';
    ids.forEach(function(id, idx) {
      var name  = (names[id] || ('#' + id)).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/"/g,'&quot;');
      var thumb = thumbs[id] || '';
      var thumbHtml = thumb
        ? '<img src="' + thumb + '" class="pedra-video-thumb" alt="">'
        : '<span class="pedra-video-thumb pedra-video-thumb-placeholder">' + (idx + 1) + '</span>';
      html += '<div class="pedra-video-row" draggable="true" data-id="' + id + '">'
            + '<span class="pedra-video-drag-handle" title="' + (videoI18n.dragHint || '') + '">⠿</span>'
            + '<span class="pedra-video-order-num">'  + (idx + 1) + '</span>'
            + thumbHtml
            + '<span class="pedra-video-row-name" title="' + name + '">' + name + '</span>'
            + '<select class="pedra-video-effect">' + effectOpts + '</select>'
            + '</div>';
    });
    return html;
  }

  function videoInitDrag(container) {
    container.querySelectorAll('.pedra-video-row').forEach(function(row) {
      row.addEventListener('dragstart', function(e) {
        _videoDragSrc = this;
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', this.dataset.id);
        setTimeout(function() { row.classList.add('pedra-video-dragging'); }, 0);
      });
      row.addEventListener('dragend', function() {
        this.classList.remove('pedra-video-dragging');
        container.querySelectorAll('.pedra-video-row').forEach(function(r) { r.classList.remove('pedra-video-drag-over'); });
        videoRenumberRows(container);
        videoUpdateCreditNote();
      });
      row.addEventListener('dragover', function(e) {
        e.preventDefault();
        e.dataTransfer.dropEffect = 'move';
        container.querySelectorAll('.pedra-video-row').forEach(function(r) { r.classList.remove('pedra-video-drag-over'); });
        if (this !== _videoDragSrc) this.classList.add('pedra-video-drag-over');
      });
      row.addEventListener('drop', function(e) {
        e.stopPropagation();
        if (_videoDragSrc && _videoDragSrc !== this) {
          var rect = this.getBoundingClientRect();
          if (e.clientY < rect.top + rect.height / 2) {
            container.insertBefore(_videoDragSrc, this);
          } else {
            container.insertBefore(_videoDragSrc, this.nextSibling);
          }
        }
      });
    });
  }

  function videoRenumberRows(container) {
    container.querySelectorAll('.pedra-video-row').forEach(function(row, idx) {
      var el = row.querySelector('.pedra-video-order-num');
      if (el) el.textContent = idx + 1;
    });
  }

  function videoUpdateCreditNote() {
    var note = document.getElementById('pedra-video-credit-note');
    if (!note) return;
    var selects   = document.querySelectorAll('#pedra-video-photo-rows .pedra-video-effect');
    var nonStatic = 0;
    selects.forEach(function(s) { if (s.value !== 'static') nonStatic++; });
    if (nonStatic === 0) {
      note.textContent = videoI18n.creditNoteStatic || '';
      note.style.color = '#9aa0a6';
    } else {
      note.textContent = (videoI18n.creditNote || '').replace('%d', nonStatic).replace('%t', nonStatic * 5);
      note.style.color = '#c5221f';
    }
  }

  window.PedraAI.openVideo = function(ids) {
    ids = (ids && ids.length) ? ids : getIds();
    currentSelectionIds = ids.slice();
    if (ids.length < 2) return;

    var container = document.getElementById('pedra-video-photo-rows');
    container.innerHTML = videoBuildRows(ids);
    videoInitDrag(container);
    container.querySelectorAll('.pedra-video-effect').forEach(function(sel) {
      sel.addEventListener('change', videoUpdateCreditNote);
    });

    var subtitle = document.getElementById('pedra-video-subtitle');
    if (subtitle) subtitle.textContent = ids.length + ' photo' + (ids.length > 1 ? 's' : '');

    videoUpdateCreditNote();

    var st = document.getElementById('pedra-video-status');
    st.textContent = ''; st.className = 'pedra-modal-status';
    document.getElementById('pedra-video-run-btn').disabled               = false;
    document.getElementById('pedra-video-ending-title').value             = '';
    document.getElementById('pedra-video-ending-subtitle').value          = '';
    document.getElementById('pedra-video-prop-chars').value               = '';
    document.getElementById('pedra-video-vertical').checked               = false;
    document.getElementById('pedra-ai-video-modal').classList.add('open');
  };

  window.PedraAI.closeVideo = function() {
    var modal = document.getElementById('pedra-ai-video-modal');
    if (modal) modal.classList.remove('open');
  };

  function videoRun() {
    var btn    = document.getElementById('pedra-video-run-btn');
    var status = document.getElementById('pedra-video-status');

    if (!serverReady) {
      status.className   = 'pedra-modal-status pedra-modal-err';
      status.textContent = '✗ ' + (videoI18n.noServer || '');
      return;
    }

    var rows = document.querySelectorAll('#pedra-video-photo-rows .pedra-video-row');
    if (!rows.length) return;

    btn.disabled       = true;
    status.className   = 'pedra-modal-status pedra-modal-run';
    status.textContent = '⚡ ' + (videoI18n.sending || '');

    var params = new URLSearchParams({
      pwg_token:                   token,
      pedra_ai_op:                 'create_video',
      pedra_video_vertical:        document.getElementById('pedra-video-vertical').checked ? '1' : '',
      pedra_video_ending_title:    document.getElementById('pedra-video-ending-title').value,
      pedra_video_ending_subtitle: document.getElementById('pedra-video-ending-subtitle').value,
      pedra_video_prop_chars:      document.getElementById('pedra-video-prop-chars').value,
    });

    rows.forEach(function(row) {
      var id  = row.dataset.id;
      var eff = (row.querySelector('.pedra-video-effect') || {}).value || 'zoom-in';
      params.append('image_ids[]', id);
      params.append('pedra_video_effect[' + id + ']', eff);
    });

    fetch(ajaxUrl, {
      method:  'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded'},
      body:    params.toString(),
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
      if (data.stat === 'ok') {
        status.className   = 'pedra-modal-status pedra-modal-ok';
        status.textContent = '✓ ' + ((data.infos && data.infos[0]) ? data.infos[0] : (videoI18n.done || ''));
        deselectAll();
        setTimeout(window.PedraAI.closeVideo, 5000);
      } else {
        status.className   = 'pedra-modal-status pedra-modal-err';
        status.textContent = '✗ ' + ((data.errors && data.errors[0]) ? data.errors[0] : (data.message || 'Error.'));
        btn.disabled = false;
      }
    })
    .catch(function(e) {
      status.className   = 'pedra-modal-status pedra-modal-err';
      status.textContent = '✗ ' + (videoI18n.networkError || '') + e.message;
      btn.disabled = false;
    });
  }

  // ── DOM bindings (expose globals for inline onclick) ─────────────────

  document.addEventListener('DOMContentLoaded', function() {
    var m = document.getElementById('pedra-ai-modal');
    if (m) m.addEventListener('click', function(e) { if (e.target === m) window.PedraAI.close(); });

    var v = document.getElementById('pedra-ai-video-modal');
    if (v) v.addEventListener('click', function(e) { if (e.target === v) window.PedraAI.closeVideo(); });
  });

  window.pedraUpdateFields = function() { pedraUpdateFields(); };
  window.pedraApplyToAll   = pedraApplyToAll;
  window.pedraRun          = pedraRun;
  window.pedraVideoRun     = videoRun;
})();
