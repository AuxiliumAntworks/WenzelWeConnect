<?php
function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Liefert einen sicheren Tag-Hintergrund mit automatisch kontrastreicher Schrift.
 * Helle Farben verwenden dunkle Schrift, dunkle Farben weiße Schrift.
 */
function wenzel_tag_badge_style(?string $backgroundColor): string
{
    $background = strtoupper(trim((string)$backgroundColor));
    if (preg_match('/^#([0-9A-F])([0-9A-F])([0-9A-F])$/', $background, $matches)) {
        $background = '#'.$matches[1].$matches[1].$matches[2].$matches[2].$matches[3].$matches[3];
    }
    if (!preg_match('/^#[0-9A-F]{6}$/', $background)) {
        $background = '#667085';
    }

    $relativeLuminance = static function (string $hex): float {
        $channels = [];
        foreach ([1, 3, 5] as $offset) {
            $channel = hexdec(substr($hex, $offset, 2)) / 255;
            $channels[] = $channel <= 0.03928 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
        }
        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    };

    $backgroundLuminance = $relativeLuminance($background);
    $dark = '#111429';
    $darkLuminance = $relativeLuminance($dark);
    $darkContrast = ($backgroundLuminance + 0.05) / ($darkLuminance + 0.05);
    $lightContrast = 1.05 / ($backgroundLuminance + 0.05);
    $text = $darkContrast >= $lightContrast ? $dark : '#FFFFFF';

    return 'background-color:'.$background.';color:'.$text.';border:1px solid rgba(17,20,41,.16)';
}

/**
 * Formatiert Benutzer für alphabetische Verantwortlichenlisten einheitlich als
 * "Nachname, Vorname". Historische Datensätze ohne getrennte Namensfelder
 * werden best-effort über das letzte Wort des Anzeigenamens einsortiert.
 */
function wenzel_user_last_first_label(array $user): string
{
    $firstName = trim((string)($user['first_name'] ?? ''));
    $lastName = trim((string)($user['last_name'] ?? ''));
    $name = trim((string)($user['name'] ?? ''));

    if ($firstName === '' && $lastName === '' && $name !== '') {
        if (str_contains($name, ',')) {
            [$lastName, $firstName] = array_pad(array_map('trim', explode(',', $name, 2)), 2, '');
        } else {
            $parts = preg_split('/\s+/u', $name) ?: [];
            $lastName = trim((string)array_pop($parts));
            $firstName = trim(implode(' ', $parts));
        }
    }

    if ($lastName !== '' && $firstName !== '') {
        return $lastName.', '.$firstName;
    }
    return $lastName !== '' ? $lastName : ($firstName !== '' ? $firstName : $name);
}

function redirect(string $path): never
{
    header('Location: ' . $path);
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        return;
    }

    // Der öffentliche UID-Check schreibt keine Daten, wird per Fetch aufgerufen
    // und muss auch dann stabil JSON liefern, wenn eine ältere Formularseite
    // noch ohne CSRF-Token im Browser-Cache liegt.
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if (in_array(rtrim($path, '/'), ['/anfrage/uid-check', '/request/uid-check'], true)) {
        return;
    }

    // Fetch()-basierte JSON-Endpunkte (z.B. WebAuthn) senden keinen klassischen
    // Form-Body, daher bleibt $_POST leer. Fallback zuerst auf den
    // X-CSRF-Token-Header, dann auf ein "csrf"-Feld im JSON-Body selbst
    // (falls ein Proxy/CDN benutzerdefinierte Header filtert).
    $token = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $sessionToken = (string)($_SESSION['_csrf'] ?? '');

    // Ist eine Admin-Sitzung vollständig abgelaufen, fehlen sowohl Benutzer
    // als auch serverseitiges CSRF-Token. Die Anmeldungskontrolle der Route
    // muss dann den sicheren Login-/Rücksprungablauf übernehmen. Würden wir
    // hier bereits mit 419 abbrechen, sähe der Benutzer fälschlich nur
    // "CSRF-Prüfung fehlgeschlagen" und käme nicht mehr zum Login zurück.
    $normalizedPath = rtrim($path, '/') ?: '/';
    if (str_starts_with($normalizedPath, '/admin')
        && empty($_SESSION['user_id'])
        && $sessionToken === '') {
        return;
    }

    if ($token === '' && str_starts_with((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
        $jsonBody = json_decode((string)file_get_contents('php://input'), true);
        $token = (string)(is_array($jsonBody) ? ($jsonBody['csrf'] ?? '') : '');
    }
    if (!hash_equals($sessionToken, $token)) {
        http_response_code(419);
        exit('Die Formularsitzung ist nicht mehr gültig. Bitte die Seite neu laden und erneut speichern.');
    }
}

function editorjs_is_json(?string $value): bool
{
    $value = trim((string)$value);
    if ($value === '' || $value[0] !== '{') {
        return false;
    }
    $data = json_decode($value, true);
    return is_array($data) && isset($data['blocks']) && is_array($data['blocks']);
}


function editorjs_clean_text(?string $value): string
{
    $text = html_entity_decode((string)$value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = str_replace(["\xC2\xA0", '&nbsp;'], ' ', $text);
    $text = strip_tags($text);
    $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
    return trim($text);
}

/**
 * Sanitizes Editor.js inline markup without preserving user-controlled attributes.
 *
 * Editor.js stores formatting as a small HTML subset. Unknown elements are
 * unwrapped so that their readable text remains, while attributes and comments
 * are always discarded. Entity-encoded markup deliberately remains text.
 */
function editorjs_clean_inline_html(string $raw): string
{
    if ($raw === '') {
        return '';
    }

    $raw = str_replace(["\xC2\xA0", '&nbsp;'], ' ', $raw);
    $dom = new DOMDocument('1.0', 'UTF-8');
    $previousLibxmlState = libxml_use_internal_errors(true);
    try {
        $loaded = $dom->loadHTML(
            '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body><div id="editorjs-inline-root">'.$raw.'</div></body></html>',
            LIBXML_HTML_NODEFDTD
        );
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($previousLibxmlState);
    }
    if (!$loaded) {
        return e($raw);
    }

    $root = $dom->getElementById('editorjs-inline-root');
    if (!$root instanceof DOMElement) {
        return e($raw);
    }

    $allowedTags = ['b', 'i', 'strong', 'em', 'u', 'br'];
    $sanitizeNode = static function (DOMNode $node) use (&$sanitizeNode, $allowedTags): void {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof DOMComment) {
                $node->removeChild($child);
                continue;
            }
            if (!$child instanceof DOMElement) {
                continue;
            }

            $sanitizeNode($child);
            if (!in_array(strtolower($child->tagName), $allowedTags, true)) {
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }
            foreach (iterator_to_array($child->attributes) as $attribute) {
                $child->removeAttribute($attribute->name);
            }
        }
    };
    $sanitizeNode($root);

    $clean = '';
    foreach ($root->childNodes as $child) {
        $clean .= $dom->saveHTML($child);
    }
    return trim($clean);
}

/**
 * Converts inline HTML from Editor.js to readable multiline plain text.
 *
 * Important: strip_tags() alone removes <br> without inserting whitespace.
 * This caused values such as "ISO 9001:2015<br>AEO" to become
 * "ISO 9001:2015AEO" in the PDF. Block endings and BR tags are therefore
 * converted before all remaining markup is removed.
 */
function editorjs_multiline_plain_text(?string $value): string
{
    $text = html_entity_decode((string)$value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = str_replace(["\xC2\xA0", '&nbsp;'], ' ', $text);
    $text = preg_replace('~<\s*br\s*/?\s*>~iu', "\n", $text) ?? $text;
    $text = preg_replace('~</\s*(?:p|div|li|h[1-6]|tr)\s*>~iu', "\n", $text) ?? $text;
    $text = strip_tags($text);
    $text = str_replace(["\r\n", "\r"], "\n", $text);

    $lines = explode("\n", $text);
    foreach ($lines as &$line) {
        $line = preg_replace('/[\t ]+/u', ' ', trim($line)) ?? trim($line);
    }
    unset($line);

    // Preserve intentional paragraphs, but avoid unlimited empty lines.
    $text = implode("\n", $lines);
    $text = preg_replace('/\n{3,}/u', "\n\n", $text) ?? $text;
    return trim($text);
}

function editorjs_block_has_visible_content(array $block): bool
{
    $type = (string)($block['type'] ?? '');
    $d = is_array($block['data'] ?? null) ? $block['data'] : [];
    if (in_array($type, ['paragraph', 'header'], true)) {
        return editorjs_clean_text((string)($d['text'] ?? '')) !== '';
    }
    if (in_array($type, ['list', 'checklist'], true)) {
        foreach ((is_array($d['items'] ?? null) ? $d['items'] : []) as $item) {
            if (editorjs_list_item_text($item) !== '') {
                return true;
            }
            if (is_array($item) && !empty($item['items']) && is_array($item['items'])) {
                foreach ($item['items'] as $child) {
                    if (editorjs_list_item_text($child) !== '') {
                        return true;
                    }
                }
            }
        }
        return false;
    }
    if ($type === 'delimiter') {
        return true;
    }
    return editorjs_clean_text((string)($d['text'] ?? '')) !== '';
}

function editorjs_has_visible_content(?string $value): bool
{
    $raw = trim((string)$value);
    if ($raw === '') {
        return false;
    }
    if (!editorjs_is_json($raw)) {
        return editorjs_clean_text($raw) !== '';
    }
    $data = json_decode($raw, true);
    foreach (($data['blocks'] ?? []) as $block) {
        if (is_array($block) && editorjs_block_has_visible_content($block)) {
            return true;
        }
    }
    return false;
}

function editorjs_list_item_text(mixed $item): string
{
    if (is_array($item)) {
        $content = '';
        if (isset($item['content'])) {
            $content = (string)$item['content'];
        } elseif (isset($item['text'])) {
            $content = (string)$item['text'];
        } elseif (isset($item['data']['text'])) {
            $content = (string)$item['data']['text'];
        }
        return editorjs_clean_text($content);
    }
    return editorjs_clean_text((string)$item);
}


function editorjs_default_unordered_list_icon_src(): string
{
    // Globales Icon aus den Design-Einstellungen. Der Asset-Endpunkt nutzt das hinterlegte main_icon
    // und fällt notfalls auf das öffentliche Wenzel-Logo zurück.
    return '/admin/asset?key=main_icon&fallback=/asset/public-logo';
}

function editorjs_unordered_list_icon_html(?string $src = null, ?float $sizeMm = null, ?float $baselineOffsetMm = null): string
{
    $src = trim((string)($src ?? editorjs_default_unordered_list_icon_src()));
    $sizeMm = $sizeMm ?? 3.2;
    $sizeMm = max(1.0, min(12.0, $sizeMm));
    $size = number_format($sizeMm, 2, '.', '');
    $marginTopMm = $baselineOffsetMm === null
        ? max(0.0, ($sizeMm < 3.2 ? 0.75 : 0.55))
        : max(0.0, min(6.0, $baselineOffsetMm));
    $marginTop = number_format($marginTopMm, 2, '.', '');
    if ($src === '') {
        return '<span style="display:inline-block;width:' . e($size) . 'mm;color:#82BC21;font-weight:bold;line-height:1;">•</span>';
    }

    // Wichtig für mPDF: Keine feste Breite UND Höhe setzen.
    // Sonst werden nicht quadratische SVG-/PNG-Icons auf ein Quadrat gezwungen und wirken gestaucht.
    // Die Einstellung definiert die sichtbare Icon-Höhe; die Breite berechnet mPDF proportional aus der Originalgrafik.
    return '<img src="' . e($src) . '" alt="" style="height:' . e($size) . 'mm;display:block;margin-top:' . e($marginTop) . 'mm;">';
}

function editorjs_list_plain_lines(array $items, int $level = 0): array
{
    $lines = [];
    foreach ($items as $item) {
        $txt = editorjs_list_item_text($item);
        if ($txt !== '') {
            $lines[] = str_repeat('  ', max(0, $level)) . '• ' . $txt;
        }
        if (is_array($item) && !empty($item['items']) && is_array($item['items'])) {
            $lines = array_merge($lines, editorjs_list_plain_lines($item['items'], $level + 1));
        }
    }
    return $lines;
}

function editorjs_plain_text(?string $value): string
{
    $raw = (string)$value;
    if (!editorjs_is_json($raw)) {
        return $raw;
    }
    $data = json_decode($raw, true);
    $parts = [];
    foreach (($data['blocks'] ?? []) as $block) {
        $type = (string)($block['type'] ?? '');
        $d = is_array($block['data'] ?? null) ? $block['data'] : [];
        if (in_array($type, ['paragraph','header'], true)) {
            $txt = editorjs_multiline_plain_text((string)($d['text'] ?? ''));
            if ($txt !== '') { $parts[] = $txt; }
        } elseif ($type === 'list') {
            $lines = editorjs_list_plain_lines(is_array($d['items'] ?? null) ? $d['items'] : []);
            if ($lines) { $parts[] = implode("\n", $lines); }
        } elseif ($type === 'checklist') {
            $lines = [];
            foreach ((is_array($d['items'] ?? null) ? $d['items'] : []) as $item) {
                $txt = editorjs_list_item_text($item);
                if ($txt !== '') { $lines[] = '□ ' . $txt; }
            }
            if ($lines) { $parts[] = implode("\n", $lines); }
        } elseif ($type === 'delimiter') {
            $parts[] = '---';
        } elseif (isset($d['text'])) {
            $txt = editorjs_multiline_plain_text((string)$d['text']);
            if ($txt !== '') { $parts[] = $txt; }
        }
    }
    return trim(implode("\n\n", $parts));
}

function editorjs_html(?string $value, array $options = []): string
{
    $raw = (string)$value;
    if (!editorjs_has_visible_content($raw)) {
        return '';
    }
    if (!editorjs_is_json($raw)) {
        return nl2br(e($raw));
    }
    $data = json_decode($raw, true);
    $html = '';
    $cleanInline = static function (string $text): string {
        // Editor.js speichert Absatzumbrüche teilweise als echte Zeilenumbrüche.
        // Für mPDF müssen diese explizit als <br> ausgegeben werden.
        $clean = editorjs_clean_inline_html($text);
        return nl2br($clean, false);
    };
    $unorderedIconSrc = isset($options['unordered_list_icon_src']) ? (string)$options['unordered_list_icon_src'] : editorjs_default_unordered_list_icon_src();
    $unorderedIconSizeMm = isset($options['unordered_list_icon_size_mm']) ? (float)$options['unordered_list_icon_size_mm'] : 3.2;
    $unorderedIconSizeMm = max(1.0, min(12.0, $unorderedIconSizeMm));
    $unorderedIconCellWidth = number_format($unorderedIconSizeMm + 2.3, 2, '.', '');
    $unorderedListFontSizePt = isset($options['unordered_list_font_size_pt']) ? (float)$options['unordered_list_font_size_pt'] : 0.0;
    $unorderedListFontSizePt = $unorderedListFontSizePt > 0
        ? max(5.0, min(18.0, $unorderedListFontSizePt))
        : 0.0;
    $unorderedListFontStyle = $unorderedListFontSizePt > 0
        ? 'font-size:'.number_format($unorderedListFontSizePt, 2, '.', '').'pt;'
        : '';
    // mPDF setzt die Textgrundlinie bei rund 0,85 em. Für die Offertbedingungen,
    // die eine eigene Schriftgröße übergeben, wird das Icon daran ausgerichtet.
    // Beide Zellen beginnen dabei mit demselben oberen Innenabstand; dadurch addiert
    // sich kein zweiter, von der Grundlinie unabhängiger Versatz mehr.
    $unorderedIconBaselineOffsetMm = $unorderedListFontSizePt > 0
        ? max(0.0, ($unorderedListFontSizePt * 25.4 / 72 * 0.85) - $unorderedIconSizeMm)
        : null;
    $unorderedIconCellPaddingTop = $unorderedListFontSizePt > 0 ? '0.7' : '0.9';
    $renderList = static function (array $items, string $tag) use (&$renderList, $cleanInline, $unorderedIconSrc, $unorderedIconSizeMm, $unorderedIconCellWidth, $unorderedListFontStyle, $unorderedIconBaselineOffsetMm, $unorderedIconCellPaddingTop): string {
        if (!$items) {
            return '';
        }
        if ($tag === 'ol') {
            $out = '<ol>';
            foreach ($items as $item) {
                $txt = editorjs_list_item_text($item);
                if ($txt === '' && (!is_array($item) || empty($item['items']))) {
                    continue;
                }
                $out .= '<li>' . $cleanInline($txt);
                if (is_array($item) && !empty($item['items']) && is_array($item['items'])) {
                    $out .= $renderList($item['items'], $tag);
                }
                $out .= '</li>';
            }
            $out .= '</ol>';
            return $out;
        }

        // Ungeordnete Aufzählungen werden als Tabelle gerendert, damit das Design-Icon
        // sowohl im Admin/HTML als auch in mPDF zuverlässig statt des Standard-Bullets erscheint.
        $out = '<table class="w-icon-list" style="width:100%;border-collapse:collapse;margin:2.5mm 0 3mm 0;'.$unorderedListFontStyle.'">';
        foreach ($items as $item) {
            $txt = editorjs_list_item_text($item);
            if ($txt === '' && (!is_array($item) || empty($item['items']))) {
                continue;
            }
            $out .= '<tr>';
            $out .= '<td style="width:' . e($unorderedIconCellWidth) . 'mm;vertical-align:top;padding:' . e($unorderedIconCellPaddingTop) . 'mm 1.4mm 0.9mm 0;">' . editorjs_unordered_list_icon_html($unorderedIconSrc, $unorderedIconSizeMm, $unorderedIconBaselineOffsetMm) . '</td>';
            $out .= '<td style="vertical-align:top;padding:0.7mm 0 0.9mm 0;'.$unorderedListFontStyle.'">' . $cleanInline($txt);
            if (is_array($item) && !empty($item['items']) && is_array($item['items'])) {
                $out .= $renderList($item['items'], $tag);
            }
            $out .= '</td></tr>';
        }
        $out .= '</table>';
        return $out;
    };
    foreach (($data['blocks'] ?? []) as $block) {
        $type = (string)($block['type'] ?? '');
        $d = is_array($block['data'] ?? null) ? $block['data'] : [];
        if ($type === 'header') {
            $text = $cleanInline((string)($d['text'] ?? ''));
            if ($text !== '') {
                $level = (int)($d['level'] ?? 3);
                $level = max(2, min(4, $level));
                $html .= '<h'.$level.'>'.$text.'</h'.$level.'>';
            }
        } elseif ($type === 'list') {
            $style = ((string)($d['style'] ?? 'unordered')) === 'ordered' ? 'ol' : 'ul';
            $items = is_array($d['items'] ?? null) ? $d['items'] : [];
            $html .= $renderList($items, $style);
        } elseif ($type === 'checklist') {
            $items = is_array($d['items'] ?? null) ? $d['items'] : [];
            $html .= $renderList($items, 'ul');
        } elseif ($type === 'delimiter') {
            $html .= '<hr>';
        } else {
            $text = $cleanInline((string)($d['text'] ?? ''));
            if ($text !== '') {
                $html .= '<p>'.$text.'</p>';
            }
        }
    }
    return $html !== '' ? $html : '';
}
