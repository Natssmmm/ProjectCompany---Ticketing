<?php
// Language support for the sidebar menus.
// The chosen language is saved in a cookie named app_lang, so PHP can render the menu in that language.

const I18N_LANGUAGES = [
    'en' => 'English',
    'tl' => 'Tagalog',
    'zh' => '中文 (Chinese)',
    'ko' => '한국어 (Korean)',
    'th' => 'ไทย (Thai)',
    'de' => 'Deutsch (German)',
];

const I18N_STRINGS = [
    'en' => [
        'nav_dashboard' => 'Dashboard', 'nav_assets' => 'Assets', 'nav_maintenance' => 'Maintenance',
        'nav_reports' => 'Reports', 'nav_accountability' => 'Accountability', 'nav_transmittal' => 'Transmittal',
        'nav_tickets' => 'Tickets', 'nav_account' => 'Account', 'nav_it_accounts' => 'IT Accounts',
        'nav_itarp' => 'ITARP', 'nav_security' => 'Security Status', 'nav_language' => 'Language',
        'nav_metrics' => 'Dashboard Metrics', 'nav_request_form' => 'Asset Request Form', 'nav_request' => 'Asset Request',
        'nav_processed' => 'Processed Request', 'nav_purchasing' => 'Purchasing PO', 'nav_accounting' => 'Accounting',
        'nav_returned' => 'Returned Assets', 'nav_turnover' => 'Turn Over', 'nav_itamm' => 'ITAMM', 'nav_logout' => 'Logout',
    ],
    'tl' => [
        'nav_dashboard' => 'Dashboard', 'nav_assets' => 'Mga Asset', 'nav_maintenance' => 'Maintenance',
        'nav_reports' => 'Mga Ulat', 'nav_accountability' => 'Pananagutan', 'nav_transmittal' => 'Transmittal',
        'nav_tickets' => 'Mga Ticket', 'nav_account' => 'Account', 'nav_it_accounts' => 'IT Accounts',
        'nav_itarp' => 'ITARP', 'nav_security' => 'Katayuan ng Seguridad', 'nav_language' => 'Wika',
        'nav_metrics' => 'Dashboard Metrics', 'nav_request_form' => 'Form ng Request ng Asset', 'nav_request' => 'Request ng Asset',
        'nav_processed' => 'Naprosesong Request', 'nav_purchasing' => 'Purchasing PO', 'nav_accounting' => 'Accounting',
        'nav_returned' => 'Mga Ibinalik na Asset', 'nav_turnover' => 'Turn Over', 'nav_itamm' => 'ITAMM', 'nav_logout' => 'Mag-logout',
    ],
    'zh' => [
        'nav_dashboard' => '仪表板', 'nav_assets' => '资产', 'nav_maintenance' => '维护',
        'nav_reports' => '报告', 'nav_accountability' => '责任归属', 'nav_transmittal' => '移交单',
        'nav_tickets' => '工单', 'nav_account' => '账户', 'nav_it_accounts' => 'IT 账户',
        'nav_itarp' => 'ITARP', 'nav_security' => '安全状态', 'nav_language' => '语言',
        'nav_metrics' => '仪表板指标', 'nav_request_form' => '资产申请表', 'nav_request' => '资产申请',
        'nav_processed' => '已处理申请', 'nav_purchasing' => '采购订单', 'nav_accounting' => '会计',
        'nav_returned' => '已归还资产', 'nav_turnover' => '移交', 'nav_itamm' => 'ITAMM', 'nav_logout' => '退出登录',
    ],
    'ko' => [
        'nav_dashboard' => '대시보드', 'nav_assets' => '자산', 'nav_maintenance' => '유지보수',
        'nav_reports' => '보고서', 'nav_accountability' => '책임 관리', 'nav_transmittal' => '이관서',
        'nav_tickets' => '티켓', 'nav_account' => '계정', 'nav_it_accounts' => 'IT 계정',
        'nav_itarp' => 'ITARP', 'nav_security' => '보안 상태', 'nav_language' => '언어',
        'nav_metrics' => '대시보드 지표', 'nav_request_form' => '자산 요청 양식', 'nav_request' => '자산 요청',
        'nav_processed' => '처리된 요청', 'nav_purchasing' => '구매 PO', 'nav_accounting' => '회계',
        'nav_returned' => '반납된 자산', 'nav_turnover' => '인계', 'nav_itamm' => 'ITAMM', 'nav_logout' => '로그아웃',
    ],
    'th' => [
        'nav_dashboard' => 'แดชบอร์ด', 'nav_assets' => 'ทรัพย์สิน', 'nav_maintenance' => 'การบำรุงรักษา',
        'nav_reports' => 'รายงาน', 'nav_accountability' => 'ความรับผิดชอบ', 'nav_transmittal' => 'ใบส่งมอบ',
        'nav_tickets' => 'ทิกเก็ต', 'nav_account' => 'บัญชี', 'nav_it_accounts' => 'บัญชี IT',
        'nav_itarp' => 'ITARP', 'nav_security' => 'สถานะความปลอดภัย', 'nav_language' => 'ภาษา',
        'nav_metrics' => 'ตัวชี้วัดแดชบอร์ด', 'nav_request_form' => 'แบบฟอร์มขอทรัพย์สิน', 'nav_request' => 'คำขอทรัพย์สิน',
        'nav_processed' => 'คำขอที่ดำเนินการแล้ว', 'nav_purchasing' => 'ใบสั่งซื้อ PO', 'nav_accounting' => 'บัญชี',
        'nav_returned' => 'ทรัพย์สินที่คืนแล้ว', 'nav_turnover' => 'การส่งมอบ', 'nav_itamm' => 'ITAMM', 'nav_logout' => 'ออกจากระบบ',
    ],
    'de' => [
        'nav_dashboard' => 'Dashboard',
        'nav_assets' => 'Assets',
        'nav_maintenance' => 'Wartung',
        'nav_reports' => 'Berichte',
        'nav_accountability' => 'Verantwortung',
        'nav_transmittal' => 'Begleitschein',
        'nav_tickets' => 'Tickets',
        'nav_account' => 'Konto',
        'nav_it_accounts' => 'IT-Konten',
        'nav_itarp' => 'ITARP',
        'nav_security' => 'Sicherheitsstatus',
        'nav_language' => 'Sprache',
        'nav_metrics' => 'Dashboard-Kennzahlen',
        'nav_request_form' => 'Anfrageformular für Assets',
        'nav_request' => 'Asset-Anfrage',
        'nav_processed' => 'Bearbeitete Anfragen',
        'nav_purchasing' => 'Einkauf PO',
        'nav_accounting' => 'Buchhaltung',
        'nav_returned' => 'Zurückgegebene Assets',
        'nav_turnover' => 'Übergabe',
        'nav_itamm' => 'ITAMM',
        'nav_logout' => 'Abmelden',
    ],
];

function i18n_lang(): string {
    $lang = (string)($_COOKIE['app_lang'] ?? 'en');
    return array_key_exists($lang, I18N_LANGUAGES) ? $lang : 'en';
}

function i18n_t(string $key): string {
    $lang = i18n_lang();
    return I18N_STRINGS[$lang][$key] ?? I18N_STRINGS['en'][$key] ?? $key;
}

// Full-page translation. The dictionary is i18n_dict.json (English text => translations).
// Only the chosen language is sent to the browser, and the browser swaps the text on load.
function i18n_map(): array {
    static $all = null;
    if ($all === null) {
        $raw = @file_get_contents(__DIR__ . '/i18n_dict.json');
        $all = $raw ? (json_decode($raw, true) ?: []) : [];
    }
    $lang = i18n_lang();
    if ($lang === 'en') {
        return [];
    }
    $map = [];
    foreach ($all as $english => $langs) {
        if (!empty($langs[$lang])) {
            $map[$english] = $langs[$lang];
        }
    }
    return $map;
}

// Put this just before </body> on every page.
function i18n_apply(string $prefix = ''): string {
    $json = json_encode(i18n_map(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    $html = '<link rel="stylesheet" href="' . htmlspecialchars($prefix) . 'corporate-theme.css">';
    $html .= '<script>window.APP_LANG = ' . json_encode(i18n_lang()) . '; window.APP_I18N = ' . $json . ';</script>';
    $html .= '<script src="' . htmlspecialchars($prefix) . 'i18n.js"></script>';
    return $html;
}

// Small language dropdown. Put it next to the Light/Dark toggle on each page.
function i18n_selector(): string {
    $current = i18n_lang();
    $html = '<select class="lang-select" aria-label="Language" title="Language" style="padding:8px 10px;border-radius:10px;border:1px solid var(--company-green,#218838);background:var(--surface,#193026);color:var(--text,#eef8f1);font:inherit;font-weight:700;font-size:.85rem;cursor:pointer;">';
    foreach (I18N_LANGUAGES as $code => $label) {
        $html .= '<option value="' . $code . '"' . ($code === $current ? ' selected' : '') . '>' . htmlspecialchars($label) . '</option>';
    }
    $html .= '</select>';
    return $html;
}
