<?php
/**
 * Company and department lists used by the accountability, transmittal,
 * asset return forms and their printable views.
 * Stored value = short code (kept so existing records still match).
 */

const COMPANY_CATALOG = [
    'CMI'   => ['name' => 'CHENMITCH MARKETING INC.',                     'logo' => 'images/CMI.png'],
    'HBP'   => ['name' => 'HAPPYBEE PACKAGING INC.',                      'logo' => 'images/HBP.png'],
    'BCP'   => ['name' => 'BESTCHOICE PACKAGING INC.',                    'logo' => 'images/BCP.png'],
    'SPM'   => ['name' => "ST PAULINA'S MARKETING INC.",                  'logo' => 'images/SPM.png'],
    'JFS'   => ['name' => 'JEFFREY AND SONS REALTY AND DEVELOPMENT INC.', 'logo' => 'images/JFS.png'],
    'JDS'   => ['name' => 'JD SONS',                                 'logo' => 'images/JDS.png'],
    'PC'    => ['name' => 'PARTYCHOICE GLOBAL INC.',                      'logo' => 'images/PCG.png'],
    'HPC'   => ['name' => 'HAPPYCHOICE DISPOSABLE PACKAGING INC.',        'logo' => 'images/HPC.png'],
    'GC'    => ['name' => 'GREENCHOICE TISSUE PRODUCTS INC.',             'logo' => 'images/GC.png'],
    'BBAKE' => ['name' => 'HAPPYBEE BAKING DEPOT',                        'logo' => 'images/HBD.png'],
    'JCD'   => ['name' => 'JCD HOLDINGS',                                 'logo' => 'images/JCD.png'],
    'LKL'   => ['name' => 'LIONKING LOGISTICS',                           'logo' => 'images/LKL.png'],
];

const ACCOUNTABILITY_DEPARTMENTS = [
    'IT DEPARTMENT',
    'HR DEPARTMENT',
    'EXECUTIVE',
    'PURCHASING DEPARTMENT',
    'ACCOUNTING DEPARTMENT',
    'SALES DEPARTMENT',
    'OPERATION DEPARTMENT',
    'LOGISTICS DEPARTMENT',
];

function company_codes(): array
{
    return array_keys(COMPANY_CATALOG);
}

/** Returns ['name' => ..., 'logo' => ...] for a code; unknown codes fall back to the code itself. */
function company_profile(string $code): array
{
    $code = strtoupper(trim($code));
    if (isset(COMPANY_CATALOG[$code])) {
        return COMPANY_CATALOG[$code];
    }
    return ['name' => $code, 'logo' => 'images/BCP.png'];
}

/** Outputs the shared CSS and JS for company_picker_html() once per page. */
function company_picker_assets(): string
{
    static $done = false;
    if ($done) return '';
    $done = true;
    return <<<HTML
<style>
.cpick { position: relative; width: 100%; }
.cpick-proxy { position: absolute; opacity: 0; pointer-events: none; height: 1px; width: 1px; left: 0; bottom: 0; }
.cpick-btn { width: 100%; display: flex; align-items: center; gap: 10px; min-height: 44px; padding: 8px 12px; border-radius: 10px; border: 1px solid rgba(128,160,200,.35); background: rgba(15,27,51,.6); color: inherit; font: inherit; text-align: left; cursor: pointer; }
.cpick-current { display: flex; align-items: center; gap: 10px; min-width: 0; }
.cpick-current.cpick-placeholder { opacity: .65; }
.cpick-logo { width: 28px; height: 28px; object-fit: contain; flex: 0 0 28px; }
.cpick-menu { position: absolute; z-index: 1000; left: 0; right: 0; top: calc(100% + 4px); margin: 0; padding: 6px; list-style: none; max-height: 340px; overflow: auto; border-radius: 12px; background: #0f1b33; color: #e6f0ff; border: 1px solid rgba(128,160,200,.35); box-shadow: 0 12px 30px rgba(0,0,0,.35); }
.cpick-menu[hidden] { display: none; }
.cpick-menu li { display: flex; align-items: center; gap: 10px; padding: 9px 10px; border-radius: 8px; cursor: pointer; font-size: .92rem; }
.cpick-menu li:hover { background: rgba(52,179,90,.14); }
.cpick-menu li.cpick-selected { font-weight: 700; }
[data-theme="light"] .cpick-btn { background: #ffffff; color: #1f3326; border-color: rgba(16,35,60,.2); }
[data-theme="light"] .cpick-menu { background: #ffffff; color: #1f3326; border-color: rgba(16,35,60,.2); }
[data-theme="light"] .cpick-menu li:hover { background: rgba(33,136,56,.1); }
</style>
<script>
(function () {
  function closeAll() {
    document.querySelectorAll('[data-cpick] .cpick-menu').forEach(function (m) { m.hidden = true; });
  }
  document.querySelectorAll('[data-cpick]').forEach(function (root) {
    var btn = root.querySelector('.cpick-btn');
    var menu = root.querySelector('.cpick-menu');
    var hid = root.querySelector('.cpick-value');
    var proxy = root.querySelector('.cpick-proxy');
    var cur = root.querySelector('.cpick-current');
    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      var willOpen = menu.hidden;
      closeAll();
      menu.hidden = !willOpen;
    });
    menu.querySelectorAll('li').forEach(function (li) {
      li.addEventListener('click', function (e) {
        e.stopPropagation();
        var v = li.getAttribute('data-value') || '';
        hid.value = v;
        proxy.value = v;
        cur.innerHTML = li.innerHTML;
        cur.classList.toggle('cpick-placeholder', v === '');
        menu.querySelectorAll('li').forEach(function (x) { x.classList.toggle('cpick-selected', x === li); });
        menu.hidden = true;
      });
    });
  });
  document.addEventListener('click', closeAll);
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeAll(); });
})();
</script>
HTML;
}

/**
 * Logo-left, full-name-right company dropdown.
 * Renders a hidden input named $fieldName so the code is posted like a normal select.
 */
function company_picker_html(string $fieldName, string $selected = '', bool $required = false, string $id = ''): string
{
    $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $selected = strtoupper(trim($selected));
    $idAttr = $id !== '' ? ' id="' . $h($id) . '"' : '';

    $currentHtml = '<span class="cpick-placeholder-text">Select Company</span>';
    $currentClass = 'cpick-current cpick-placeholder';
    if ($selected !== '' && isset(COMPANY_CATALOG[$selected])) {
        $p = COMPANY_CATALOG[$selected];
        $currentHtml = '<img class="cpick-logo" src="' . $h($p['logo']) . '" alt="" onerror="this.style.display=\'none\'"><span>' . $h($p['name']) . '</span>';
        $currentClass = 'cpick-current';
    }

    $items = '<li role="option" data-value="">Select Company</li>';
    foreach (COMPANY_CATALOG as $code => $p) {
        $sel = $code === $selected ? ' cpick-selected' : '';
        $items .= '<li role="option" data-value="' . $h($code) . '" class="' . trim($sel) . '"><img class="cpick-logo" src="' . $h($p['logo']) . '" alt="" onerror="this.style.display=\'none\'"><span>' . $h($p['name']) . '</span></li>';
    }

    $req = $required ? ' required' : '';
    return '<div class="cpick" data-cpick>'
        . '<input type="hidden" class="cpick-value" name="' . $h($fieldName) . '" value="' . $h($selected) . '">'
        . '<input type="text" class="cpick-proxy" tabindex="-1" aria-hidden="true" value="' . $h($selected) . '"' . $req . '>'
        . '<button type="button" class="cpick-btn"' . $idAttr . ' aria-haspopup="listbox" aria-expanded="false"><span class="' . $currentClass . '">' . $currentHtml . '</span></button>'
        . '<ul class="cpick-menu" role="listbox" hidden>' . $items . '</ul>'
        . '</div>';
}
