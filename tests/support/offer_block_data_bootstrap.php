<?php
declare(strict_types=1);

require_once __DIR__.'/offer_service_options_bootstrap.php';

// The extracted data, editor and template classes are autoloaded unchanged.
// Load only their remaining global formatting/parser dependencies. Settings,
// unrelated block classification and persistence use isolated test boundaries.
(static function(): void {
    $source = (string)file_get_contents(__DIR__.'/../../public/index.php');
    foreach ([
        'offer_allowed_text_aligns', 'offer_normalize_text_align',
        'offer_page_break_mode_options', 'offer_normalize_page_break_mode',
        'offer_default_keep_together_for_block', 'offer_scale_headers_for_output',
        'offer_scale_rows_from_text', 'offer_scale_rows_from_lines',
        'offer_structured_text_lines', 'offer_normalize_currency_token', 'parse_pipe_headers',
        'wenzel_ftl_loading_type_normalize', 'wenzel_ftl_loading_type_label',
    ] as $name) {
        if (!preg_match('/^function '.preg_quote($name, '/').'\([^\n]*\n.*?^}\n/ms', $source, $match)) {
            throw new RuntimeException('Shared block-data dependency missing: '.$name);
        }
        eval($match[0]);
    }
})();

function offer_setting_value(string $key, string $default = ''): string { return $GLOBALS['blockDataTestSettings'][$key] ?? $default; }
function offer_is_intro_pdf_block(array $block): bool { return ($block['block_code'] ?? '') === 'intro.signature'; }
function offer_is_freight_matrix_block(array $block): bool { return str_starts_with((string)($block['block_code'] ?? ''), 'freight.') && !str_contains((string)$block['block_code'], 'spot'); }
function offer_is_logistics_group_block(array $block): bool { return App\Services\OfferBlockEditorRegistry::kind($block) === 'logistics_group'; }
function wenzel_offer_is_payment_terms_block(array $block): bool { return ($block['block_code'] ?? '') === 'logistics.payment_terms'; }
function wenzel_offer_payment_terms_content_template(): string { return '{customer_payment_terms}'; }
