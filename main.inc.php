<?php
/*
Plugin Name: Pedra AI
Version: 1.2.0
Description: Real estate photo processing via Pedra AI API (virtual staging, renovation, enhancement, etc.)
Plugin URI: https://pedra.ai
Author: Piwigo User
Author URI:
Has Settings: true
*/

defined('PHPWG_ROOT_PATH') or die('Hacking attempt!');

// Define jobs table constant using the configured DB prefix
global $prefixeTable;
if (!defined('PEDRA_AI_JOBS_TABLE')) {
  define('PEDRA_AI_JOBS_TABLE', $prefixeTable . 'pedra_ai_jobs');
}

// Pedra AI available operations
define('PEDRA_AI_OPERATIONS', serialize([
  'furnish',
  'empty_room',
  'renovation',
  'edit_via_prompt',
  'remove_object',
  'enhance',
  'enhance_and_correct_perspective',
  'sky_blue',
  'blur',
]));


add_event_handler('init',                         'pedra_ai_init');
add_event_handler('loc_begin_index',              'pedra_ai_assign_template_vars');
add_event_handler('loc_after_page_header',        'pedra_ai_inject_widget');
add_event_handler('loc_after_page_header',        'pedra_ai_inject_modal');
add_event_handler('loc_end_index',                'pedra_ai_include_selection_action');
add_event_handler('loc_begin_element_set_global', 'pedra_ai_batch_manager_register');
add_event_handler('element_set_global_action',    'pedra_ai_batch_manager_action');
add_event_handler('loc_begin_admin',              'pedra_ai_admin_menu');

// ---------------------------------------------------------------------------

function pedra_ai_init()
{
  load_language('plugin.lang', PHPWG_PLUGINS_PATH . 'pedra_ai/language/');
}

function pedra_ai_inject_widget()
{
  global $conf;

  // Only visible to administrators
  if (!is_admin()) {
    return;
  }
  // Requires an API key to be useful
  if (empty($conf['pedra_ai_api_key'])) {
    return;
  }

  $jobs_url         = get_absolute_root_url() . 'plugins/pedra_ai/jobs.php';
  $jobs_url_credits = $jobs_url . '?credits=1';
  $config_url       = htmlspecialchars(
    get_root_url() . 'admin.php?page=plugin&section=pedra_ai/admin.php'
  );

  $label_title       = l10n('Pedra AI — Recent jobs');
  $label_no_jobs     = l10n('No recent jobs (24h)');
  $label_processing  = l10n('processing…');
  $label_view        = l10n('View photo →');
  $label_credits_pfx = l10n('credits remaining');
  $label_free_note   = l10n('Free plan — limited credits');

  $badge_html = '<span id="pedra-credit-badge" style="display:none"></span>';

  echo <<<HTML
<div id="pedra-ai-widget">
  <button id="pedra-widget-btn" title="{$label_title}" aria-expanded="false">
    ⚡{$badge_html}
  </button>
  <div id="pedra-widget-panel" role="dialog" aria-label="{$label_title}" hidden>
    <div class="pedra-panel-head">
      <strong>{$label_title}</strong>
      <span id="pedra-credits-line"></span>
      <a href="{$config_url}" class="pedra-config-link">⚙</a>
    </div>
    <div id="pedra-jobs-list"><em>{$label_no_jobs}</em></div>
  </div>
</div>
<style>
#pedra-ai-widget{position:fixed;bottom:18px;right:18px;z-index:10000;font-family:sans-serif;font-size:13px}
#pedra-widget-btn{background:#1a1a2e;color:#f0c040;border:none;border-radius:50px;padding:7px 13px;cursor:pointer;font-size:15px;font-weight:bold;box-shadow:0 2px 8px rgba(0,0,0,.35);display:flex;align-items:center;gap:5px}
#pedra-widget-btn:hover{background:#2c2c54}
#pedra-credit-badge{background:#f0c040;color:#1a1a2e;border-radius:10px;padding:1px 7px;font-size:11px;font-weight:700;min-width:20px;text-align:center}
#pedra-widget-panel{background:#fff;border:1px solid #ddd;border-radius:8px;box-shadow:0 4px 20px rgba(0,0,0,.18);width:320px;max-height:440px;overflow-y:auto;position:absolute;bottom:48px;right:0;padding:0}
.pedra-panel-head{background:#1a1a2e;color:#fff;padding:10px 14px;border-radius:7px 7px 0 0;display:flex;align-items:center;gap:8px}
.pedra-panel-head strong{flex:1}
#pedra-credits-line{font-size:12px;opacity:.85;white-space:nowrap}
.pedra-config-link{color:#f0c040;text-decoration:none;font-size:15px}
#pedra-jobs-list{padding:10px 14px}
.pedra-job{padding:5px 0;border-bottom:1px solid #f0f0f0;display:flex;align-items:flex-start;gap:6px;font-size:12px}
.pedra-job:last-child{border-bottom:none}
.pedra-job-icon{font-size:14px;min-width:16px}
.pedra-job-body{flex:1;min-width:0}
.pedra-job-name{font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.pedra-job-op{color:#888;font-size:11px}
.pedra-job-link{font-size:11px;color:#0073aa;text-decoration:none}
</style>
<script>
(function($){
  var JOBS_URL         = <?= json_encode($jobs_url) ?>;
  var JOBS_CREDITS_URL = <?= json_encode($jobs_url_credits) ?>;
  var labelProcessing  = <?= json_encode($label_processing) ?>;
  var labelNoJobs      = <?= json_encode($label_no_jobs) ?>;
  var labelView        = <?= json_encode($label_view) ?>;
  var labelCreditsPfx  = <?= json_encode($label_credits_pfx) ?>;
  var labelFreeNote    = <?= json_encode($label_free_note) ?>;

  var isOpen = false;

  function statusIcon(status) {
    return {done:'✅', error:'❌', processing:'⏳', pending:'⏳'}[status] || '•';
  }

  function renderJobs(jobs) {
    if (!jobs || jobs.length === 0) {
      return '<em>' + labelNoJobs + '</em>';
    }
    return jobs.map(function(j) {
      var link = j.photo_url
        ? '<a class="pedra-job-link" href="' + j.photo_url + '" target="_blank">' + labelView + '</a>'
        : (j.status === 'processing' ? '<em>' + labelProcessing + '</em>' : '');
      var err  = j.error ? '<span style="color:#c0392b;font-size:11px">' + j.error.substring(0, 80) + '</span>' : '';
      return '<div class="pedra-job">'
           + '<span class="pedra-job-icon">' + statusIcon(j.status) + '</span>'
           + '<div class="pedra-job-body">'
           + '<div class="pedra-job-name">' + j.name + '</div>'
           + '<div class="pedra-job-op">' + j.operation + '</div>'
           + err + link
           + '</div></div>';
    }).join('');
  }

  function updateCredits(plan, credits) {
    if (credits === null || credits === undefined) return;
    var badge = $('#pedra-credit-badge');
    badge.text(credits).show();
    var line  = '';
    if (plan && plan !== 'unknown') {
      line = credits + ' ' + labelCreditsPfx + ' (' + plan + ')';
      if (plan === 'free') line += ' — ' + labelFreeNote;
    } else {
      line = credits + ' ' + labelCreditsPfx;
    }
    $('#pedra-credits-line').text(line);
    // Update batch manager panel if present
    $('#pedra-batch-credits').text(credits + ' ' + labelCreditsPfx);
    // Update modal footer
    var modalLine = document.getElementById('pedra-modal-credits-line');
    if (modalLine) modalLine.textContent = line;
  }

  // Pre-fetch credits on page load so badge and modal are ready immediately
  $.getJSON(JOBS_CREDITS_URL, function(data) {
    if (data.live_credits !== null && data.live_credits !== undefined) {
      updateCredits(data.live_plan, data.live_credits);
    }
  });

  $('#pedra-widget-btn').on('click', function() {
    isOpen = !isOpen;
    var panel = $('#pedra-widget-panel');
    panel.prop('hidden', !isOpen);
    $(this).attr('aria-expanded', isOpen);

    if (isOpen) {
      // Fetch jobs (fast DB query, no Pedra API call — credits already pre-fetched on page load)
      $.getJSON(JOBS_URL, function(data) {
        $('#pedra-jobs-list').html(renderJobs(data.jobs));
      });
    }
  });

  // Close panel when clicking outside
  $(document).on('click', function(e) {
    if (isOpen && !$(e.target).closest('#pedra-ai-widget').length) {
      isOpen = false;
      $('#pedra-widget-panel').prop('hidden', true);
      $('#pedra-widget-btn').attr('aria-expanded', false);
    }
  });
})(jQuery);
</script>
HTML;
}

function pedra_ai_include_selection_action()
{
  global $template, $conf;

  if (!is_admin() || empty($conf['pedra_ai_api_key'])) {
    return;
  }

  $template->func_combine_script(array(
    'id' => 'pedra-ai-photo-selection-action',
    'path' => 'plugins/pedra_ai/js/photo-selection-action.js',
    'version' => '1.2.1',
    'load' => 'footer',
  ), null);
}

function pedra_ai_inject_modal()
{
  global $conf;

  if (!is_admin() || empty($conf['pedra_ai_api_key'])) {
    return;
  }

  $ajax_url     = get_root_url() . 'plugins/pedra_ai/ajax.php';
  $token        = hash_hmac('md5', $conf['pedra_ai_api_key'], $conf['secret_key']);
  $server_ready = !empty($conf['pedra_ai_server_url']) && !empty($conf['pedra_ai_server_token']);

  $boot = array(
    'ajax_url'          => $ajax_url,
    'token'             => $token,
    'server_configured' => $server_ready,
    'i18n' => array(
      'photoSelected'        => l10n('%d photo selected'),
      'photosSelected'       => l10n('%d photos selected'),
      'sending'              => l10n('%d photo(s) sent to Pedra AI… (~30s per photo)'),
      'done'                 => l10n('Processing complete. Check the widget above to see results.'),
      'networkError'         => l10n('Network error: '),
      'promptPlaceholder'    => l10n('Describe modifications...'),
      'blurPlaceholder'      => l10n('faces, license plates...'),
      'promptPlaceholderEsc' => l10n('Describe modifications...'),
      'blurPlaceholderEsc'   => l10n('faces, license plates...'),
    ),
    'video_i18n' => array(
      'dragHint'         => l10n('Drag to reorder'),
      'sending'          => l10n('Submitting video job...'),
      'done'             => l10n('Video job submitted. Processing in background.'),
      'noServer'         => l10n('Processing server not configured. Set Server URL and Token in Pedra AI settings.'),
      'networkError'     => l10n('Network error: '),
      'creditNote'       => l10n('%d non-static frame(s) x 5 credits = %t credits'),
      'creditNoteStatic' => l10n('All frames are static - 0 credits'),
    ),
    'style_labels' => array(
      'Modern' => l10n('Modern'), 'Minimalist' => l10n('Minimalist'),
      'Scandinavian' => l10n('Scandinavian'), 'Industrial' => l10n('Industrial'),
      'Bohemian' => l10n('Bohemian'), 'Mid-century modern' => l10n('Mid-century modern'),
      'Traditional' => l10n('Traditional'), 'Mediterranean' => l10n('Mediterranean'),
      'Coastal' => l10n('Coastal'), 'Rustic' => l10n('Rustic'),
      'Farmhouse' => l10n('Farmhouse'), 'Contemporary' => l10n('Contemporary'),
    ),
    'room_labels' => array(
      'Bedroom' => l10n('Bedroom'),
      'Living room' => l10n('Living room'),
      'Kitchen' => l10n('Kitchen'),
      'Office' => l10n('Office'),
      'Terrace' => l10n('Terrace'),
      'Dining room' => l10n('Dining room'),
      'Bathroom' => l10n('Bathroom'),
      'Entrance' => l10n('Entrance'),
      'Kitchen + Living room' => l10n('Kitchen + Living room'),
      'Dining + Living room' => l10n('Dining + Living room'),
      'House' => l10n('House'),
    ),
  );

  $root = get_root_url();
  $h = function($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };

  echo '<script>window.PEDRA_AI_BOOT=' . json_encode($boot) . ';</script>';
  echo '<link rel="stylesheet" href="' . $h($root . 'plugins/pedra_ai/css/modal.css') . '">';
  echo '<script defer src="' . $h($root . 'plugins/pedra_ai/js/modal.js?v=1.3.0') . '"></script>';

  $icon_bolt = '<svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" style="vertical-align:-3px;margin-right:6px"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>';
  $icon_vid  = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-3px;margin-right:6px"><rect x="2" y="7" width="20" height="15" rx="2"/><polyline points="17 2 12 7 7 2"/></svg>';

  $style_opts = array('Modern','Minimalist','Scandinavian','Industrial','Bohemian','Mid-century modern','Traditional','Mediterranean','Coastal','Rustic','Farmhouse','Contemporary');
  $room_opts  = array('Bedroom','Living room','Kitchen','Office','Terrace','Dining room','Bathroom','Entrance','Kitchen + Living room','Dining + Living room','House');

  $style_html = '';
  foreach ($style_opts as $sv) {
    $style_html .= '<option value="' . $h($sv) . '">' . $h(l10n($sv)) . '</option>';
  }
  $room_html = '';
  foreach ($room_opts as $rv) {
    $room_html .= '<option value="' . $h($rv) . '">' . $h(l10n($rv)) . '</option>';
  }
  $op_map = array(
    'enhance' => 'General photo enhancement',
    'furnish' => 'Add virtual furniture to an empty room',
    'empty_room' => 'Remove furniture from a room',
    'renovation' => 'Simulate a renovation',
    'edit_via_prompt' => 'Modify via text prompt (prompt field required)',
    'remove_object' => 'Remove an unwanted object',
    'enhance_and_correct_perspective' => 'Enhancement + perspective correction',
    'sky_blue' => 'Replace sky with blue sky',
    'blur' => 'Background blur',
  );
  $ops_html = '';
  foreach ($op_map as $ov => $ol) {
    $ops_html .= '<option value="' . $h($ov) . '">' . $h(l10n($ol)) . '</option>';
  }

  echo '
<div id="pedra-ai-modal" class="pedra-modal-overlay">
  <div class="pedra-modal-box">
    <h3 class="pedra-modal-title">' . $icon_bolt . $h(l10n('Pedra AI — Process photos')) . '</h3>
    <p id="pedra-modal-subtitle" class="pedra-modal-sub"></p>
    <label class="pedra-modal-label" style="margin-top:14px">' . $h(l10n('Operation')) . '</label>
    <select id="pedra-op" class="pedra-select" style="width:100%;margin-top:6px" onchange="pedraUpdateFields()">' . $ops_html . '</select>
    <div id="pedra-style-row" style="display:none;margin-top:12px">
      <label class="pedra-modal-label">' . $h(l10n('Style')) . '</label>
      <select id="pedra-style" class="pedra-select" style="width:100%;margin-top:6px">' . $style_html . '</select>
    </div>
    <div id="pedra-roomtype-row" style="display:none;margin-top:12px">
      <label class="pedra-modal-label">' . $h(l10n('Room type')) . '</label>
      <select id="pedra-roomtype" class="pedra-select" style="width:100%;margin-top:6px">' . $room_html . '</select>
    </div>
    <div id="pedra-creativity-row" style="display:none;margin-top:12px">
      <label class="pedra-modal-label">' . $h(l10n('Creativity')) . '</label>
      <select id="pedra-creativity" class="pedra-select" style="width:100%;margin-top:6px">
        <option value="Medium" selected>' . $h(l10n('Medium (2 credits)')) . '</option>
        <option value="High">' . $h(l10n('High - faster (1 credit)')) . '</option>
      </select>
    </div>
    <div id="pedra-windows-row" style="display:none;margin-top:10px">
      <label class="pedra-modal-check"><input type="checkbox" id="pedra-preserve-windows"> ' . $h(l10n('Preserve windows')) . '</label>
    </div>
    <div id="pedra-reno-furnish-row" style="display:none;margin-top:6px">
      <label class="pedra-modal-check"><input type="checkbox" id="pedra-reno-furnish" onchange="pedraUpdateFields()"> ' . $h(l10n('Add furniture after renovation')) . '</label>
    </div>
    <div id="pedra-preserve-row" style="display:none;margin-top:10px">
      <label class="pedra-modal-check"><input type="checkbox" id="pedra-preserve-framing"> ' . $h(l10n('Preserve original framing')) . '</label>
    </div>
    <div id="pedra-blur-row" style="display:none;margin-top:12px">
      <label class="pedra-modal-label">' . $h(l10n('Objects to blur')) . ' <span style="color:#c5221f">*</span></label>
      <input type="text" id="pedra-blur-objects" class="pedra-modal-input" placeholder="' . $h(l10n('e.g. faces, license plates')) . '" style="margin-top:6px">
    </div>
    <div id="pedra-prompt-row" style="display:none;margin-top:12px">
      <label class="pedra-modal-label">' . $h(l10n('Prompt')) . ' <span style="color:#c5221f">*</span></label>
      <input type="text" id="pedra-prompt" class="pedra-modal-input" placeholder="' . $h(l10n('Describe modifications...')) . '" style="margin-top:6px">
    </div>
    <div id="pedra-per-photo-wrap" style="display:none;margin-top:12px">
      <div class="pedra-apply-all-row" id="pedra-apply-all-row">
        <span class="pedra-apply-all-label">' . $h(l10n('Apply to all')) . '</span>
        <select id="pedra-all-style" class="pedra-apply-select" style="display:none">' . $style_html . '</select>
        <select id="pedra-all-roomtype" class="pedra-apply-select" style="display:none">' . $room_html . '</select>
        <input type="text" id="pedra-all-text" class="pedra-apply-input" placeholder="" style="display:none">
        <button class="pedra-apply-btn" onclick="pedraApplyToAll()">' . $h(l10n('Apply')) . ' &#x25B6;</button>
      </div>
      <div id="pedra-photo-rows" class="pedra-photo-rows"></div>
    </div>
    <label class="pedra-modal-label" style="margin-top:14px">' . $h(l10n('Save mode')) . '</label>
    <div class="pedra-modal-modes">
      <label class="pedra-modal-radio">
        <input type="radio" name="pedra-save" value="new" checked>
        <span>' . $h(l10n('Save as new photo')) . '</span>
        <small>' . $h(l10n('New photo — original is kept')) . '</small>
      </label>
      <label class="pedra-modal-radio">
        <input type="radio" name="pedra-save" value="overwrite">
        <span>' . $h(l10n('Overwrite original photo')) . '</span>
        <small>' . $h(l10n('Overwrite — irreversible')) . '</small>
      </label>
    </div>
    <div id="pedra-status" class="pedra-modal-status"></div>
    <div class="pedra-modal-actions" style="margin-top:20px">
      <span id="pedra-modal-credits-line" style="font-size:11px;color:#888;margin-right:auto;align-self:center"></span>
      <button class="pedra-btn-cancel" onclick="PedraAI.close()">' . $h(l10n('Cancel')) . '</button>
      <button class="pedra-run-btn" id="pedra-run-btn" onclick="pedraRun()">' . $icon_bolt . $h(l10n('Launch processing')) . '</button>
    </div>
  </div>
</div>
<div id="pedra-ai-video-modal" class="pedra-modal-overlay">
  <div class="pedra-modal-box pedra-modal-video">
    <h3 class="pedra-modal-title">' . $icon_vid . $h(l10n('Pedra AI — Create video')) . '</h3>
    <p class="pedra-modal-sub" id="pedra-video-subtitle"></p>
    <div id="pedra-video-photo-rows" class="pedra-video-rows" style="margin-top:10px"></div>
    <div class="pedra-video-globals">
      <label class="pedra-modal-check" style="margin-bottom:8px">
        <input type="checkbox" id="pedra-video-vertical"> ' . $h(l10n('Portrait format (vertical)')) . '
      </label>
      <input type="text" id="pedra-video-ending-title"    class="pedra-modal-input" placeholder="' . $h(l10n('Ending title (optional)')) . '" style="margin-bottom:6px">
      <input type="text" id="pedra-video-ending-subtitle" class="pedra-modal-input" placeholder="' . $h(l10n('Ending subtitle (optional)')) . '" style="margin-bottom:6px">
      <input type="text" id="pedra-video-prop-chars"      class="pedra-modal-input" placeholder="' . $h(l10n('Property info (optional)')) . '">
    </div>
    <div id="pedra-video-credit-note" class="pedra-video-credit-note"></div>
    <div id="pedra-video-status" class="pedra-modal-status" style="margin-top:10px"></div>
    <div class="pedra-modal-actions" style="margin-top:16px">
      <button class="pedra-btn-cancel" onclick="PedraAI.closeVideo()">' . $h(l10n('Cancel')) . '</button>
      <button class="pedra-run-btn" id="pedra-video-run-btn" onclick="pedraVideoRun()">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-2px;margin-right:4px"><polygon points="5 3 19 12 5 21 5 3"/></svg>
        ' . $h(l10n('Create video')) . '
      </button>
    </div>
  </div>
</div>';
}

function pedra_ai_assign_template_vars()
{
  global $template, $conf;
  $server_ready = !empty($conf['pedra_ai_server_url']) && !empty($conf['pedra_ai_server_token']);
  $template->assign('PEDRA_SERVER_CONFIGURED', $server_ready);
}

function pedra_ai_admin_menu()
{
  global $template;

  $link = get_admin_plugin_menu_link(PHPWG_PLUGINS_PATH . 'pedra_ai/admin/pedra_ai_config.php');
  $template->assign('PEDRA_AI_ADMIN_LINK', $link);
  $template->set_prefilter('menubar', 'pedra_ai_add_menu_entry');
}

function pedra_ai_add_menu_entry($content, &$smarty)
{
  global $template;

  $link  = $template->get_template_vars('PEDRA_AI_ADMIN_LINK');
  $entry = '<li><a href="' . $link . '">Pedra AI</a></li>';

  // Insert after the last </li> before the closing </ul> of the Tools section
  $pattern = '#(</ul>\s*</li>\s*</ul>\s*</div>)#s';
  $replace  = $entry . '$1';
  $result   = preg_replace($pattern, $replace, $content, 1);

  return $result ?: $content;
}

// ---------------------------------------------------------------------------
// Batch Manager integration
// ---------------------------------------------------------------------------

function pedra_ai_batch_manager_register()
{
  global $template, $conf;

  if (empty($conf['pedra_ai_api_key'])) {
    return;
  }

  // Expose whether the processing server is configured so templates can show/hide video UI
  $server_ready = !empty($conf['pedra_ai_server_url']) && !empty($conf['pedra_ai_server_token']);
  $template->assign('PEDRA_SERVER_CONFIGURED', $server_ready);

  $template->append('element_set_global_plugins_actions', [
    'ID'      => 'pedra_ai',
    'NAME'    => l10n('Pedra AI Processing'),
    'CONTENT' => pedra_ai_get_action_html(),
  ]);
}

function pedra_ai_batch_manager_action($action, $collection)
{
  if ('pedra_ai' !== $action) {
    return;
  }
  if (empty($collection)) {
    return;
  }

  include_once(PHPWG_PLUGINS_PATH . 'pedra_ai/admin/pedra_ai_process.php');
  pedra_ai_process_collection($collection);
}

function pedra_ai_get_action_html(): string
{
  global $conf;

  $operations  = unserialize(PEDRA_AI_OPERATIONS);
  $default_op  = $conf['pedra_ai_default_op'] ?? 'enhance';
  $save_mode   = $conf['pedra_ai_save_mode']  ?? 'new';
  $suffix      = htmlspecialchars($conf['pedra_ai_suffix'] ?? '_pedra', ENT_QUOTES);

  $html  = '<div class="pedra-ai-action" style="padding:10px 0">';
  $html .= '<p style="margin:0 0 8px;font-size:12px;color:#555">'
         . l10n('Credits will be fetched automatically when you open the ⚡ widget.')
         . '<span id="pedra-batch-credits" style="display:none"></span></p>';
  $html .= '<label style="display:block;margin-bottom:8px"><strong>' . l10n('Operation') . ':</strong> ';
  $html .= '<select name="pedra_ai_op" style="margin-left:6px">';

  foreach ($operations as $op) {
    $selected = ($op === $default_op) ? ' selected' : '';
    $html .= '<option value="' . htmlspecialchars($op, ENT_QUOTES) . '"' . $selected . '>'
           . htmlspecialchars($op, ENT_QUOTES) . '</option>';
  }

  $html .= '</select></label>';
  $html .= '<label style="display:block;margin-bottom:8px">' . l10n('Prompt (edit_via_prompt only)') . ': ';
  $html .= '<input type="text" name="pedra_ai_prompt" placeholder="' . l10n('Describe modifications...') . '" style="width:380px;margin-left:6px"></label>';
  $html .= '<label style="display:inline-block;margin-right:16px">';
  $html .= '<input type="radio" name="pedra_ai_save_mode" value="new"' . ($save_mode === 'new' ? ' checked' : '') . '> ';
  $html .= l10n('Save as new photo') . ' <em style="color:#888">(' . l10n('suffix') . ': ' . $suffix . ')</em></label>';
  $html .= '<label style="display:inline-block">';
  $html .= '<input type="radio" name="pedra_ai_save_mode" value="overwrite"' . ($save_mode === 'overwrite' ? ' checked' : '') . '> ';
  $html .= l10n('Overwrite original') . '</label>';
  $html .= '</div>';

  return $html;
}
