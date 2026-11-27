<?php
namespace App\Admin;

final class Ui
{
    public static function alertSaved(): void
    {
        if (isset($_GET['saved'])) {
            self::toast('Änderungen wurden gespeichert.', 'success');
        }
    }

    public static function toast(string $message, string $status = 'success', string $title = ''): void
    {
        $allowed = ['success', 'danger', 'warning', 'info', 'primary'];
        if (!in_array($status, $allowed, true)) {
            $status = 'primary';
        }
        $payload = json_encode([
            'message' => $message,
            'status' => $status,
            'title' => $title,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);

        // Eine Meldung wird ausschließlich einmal in die zentrale Queue geschrieben.
        echo '<script>window.WenzelToastQueue=window.WenzelToastQueue||[];window.WenzelToastQueue.push(' . $payload . ');</script>';
    }

    /** @param array<string, scalar|null|bool> $attributes */
    private static function attributes(array $attributes): string
    {
        $html = '';
        foreach ($attributes as $name => $value) {
            $name = preg_replace('/[^a-zA-Z0-9_:\-]/', '', (string)$name) ?: '';
            if ($name === '' || $value === null || $value === false) {
                continue;
            }
            if ($value === true) {
                $html .= ' ' . e($name);
                continue;
            }
            $html .= ' ' . e($name) . '="' . e((string)$value) . '"';
        }
        return $html;
    }

    /**
     * Verbindliche Button-Komponente für neue Oberflächen.
     *
     * @param array<string, scalar|null|bool> $attributes
     */
    /**
     * Link button that follows the tenant route boundaries (decision D12): open target = normal link, closed target in the
     * current workspace = disabled button with lock and the shared tooltip instead of an error page.
     */
    public static function tenantLink(string $label, string $href, string $class = 'uk-button uk-button-default'): string
    {
        if (\App\Http\TenantAreaBoundary::opens($href)) return '<a class="'.e($class).'" href="'.e($href).'">'.e($label).'</a>';
        return '<button class="'.e($class).'" type="button" disabled title="Im aktuellen Mandanten noch nicht freigegeben"><span uk-icon="lock"></span> '.e($label).'</button>';
    }

    public static function button(
        string $label,
        string $href = '',
        string $variant = 'primary',
        string $icon = '',
        array $attributes = []
    ): string {
        $allowed = ['primary', 'main-action', 'secondary', 'danger', 'ghost'];
        if (!in_array($variant, $allowed, true)) {
            $variant = 'secondary';
        }

        $iconOnly = $label === '' && $icon !== '';
        $classes = ['wc-button', 'wc-button--' . $variant];
        if ($iconOnly) {
            $classes[] = 'wc-button--icon';
        }
        if (!empty($attributes['class'])) {
            $classes[] = (string)$attributes['class'];
        }
        $attributes['class'] = implode(' ', array_values(array_unique(preg_split('/\s+/', implode(' ', $classes)) ?: [])));
        $iconHtml = $icon !== '' ? '<span aria-hidden="true" uk-icon="' . e($icon) . '"></span>' : '';
        $content = $iconHtml . ($label !== '' ? '<span>' . e($label) . '</span>' : '');

        if ($href !== '') {
            $attributes['href'] = $href;
            return '<a' . self::attributes($attributes) . '>' . $content . '</a>';
        }

        if (!isset($attributes['type'])) {
            $attributes['type'] = 'button';
        }
        return '<button' . self::attributes($attributes) . '>' . $content . '</button>';
    }

    /**
     * Verbindlicher Dateiwähler im WeConnect-Systemdesign.
     *
     * Unterstützt durch die globale JavaScript-Erweiterung sowohl den nativen
     * Dateidialog als auch Drag-and-drop für Einzel- und Mehrfachuploads.
     *
     * @param array<string, scalar|null|bool> $attributes Zusätzliche Attribute für das file-Input.
     */
    public static function filePicker(
        string $name,
        string $id = '',
        bool $multiple = false,
        string $accept = '',
        array $attributes = []
    ): string {
        $id = $id !== '' ? $id : ('wc-file-' . preg_replace('/[^a-z0-9\-_]+/i', '-', $name));
        $inputAttributes = array_merge($attributes, [
            'class' => trim('wc-file-picker__input ' . (string)($attributes['class'] ?? '')),
            'id' => $id,
            'type' => 'file',
            'name' => $name,
            'multiple' => $multiple,
            'accept' => $accept !== '' ? $accept : null,
        ]);
        $buttonLabel = $multiple ? 'Dateien auswählen' : 'Datei auswählen';
        $emptyLabel = $multiple ? 'Dateien hier ablegen oder auswählen' : 'Datei hier ablegen oder auswählen';

        return '<div class="wc-file-picker" data-wc-file-picker data-empty-label="' . e($emptyLabel) . '">'
            . '<input' . self::attributes($inputAttributes) . '>'
            . '<label class="wc-button wc-button--secondary wc-file-picker__button" for="' . e($id) . '"><span aria-hidden="true" uk-icon="folder"></span><span>' . e($buttonLabel) . '</span></label>'
            . '<span class="wc-file-picker__name" aria-live="polite">' . e($emptyLabel) . '</span>'
            . '</div>';
    }

    /**
     * Globales Dropdown mit nativer Select-Rückfallebene.
     *
     * @param array<string|int,string> $options
     * @param array<string, scalar|null|bool> $attributes Zusätzliche Attribute für das native Select.
     */
    public static function dropdown(
        string $name,
        array $options,
        string $selected = '',
        string $id = '',
        array $attributes = []
    ): string {
        $id = $id !== '' ? $id : ('wc-dropdown-' . preg_replace('/[^a-z0-9\-_]+/i', '-', $name));
        $selectAttributes = array_merge($attributes, [
            'class' => trim('wc-select wc-dropdown__native ' . (string)($attributes['class'] ?? '')),
            'id' => $id,
            'name' => $name,
        ]);
        $optionsHtml = '';
        foreach ($options as $value => $label) {
            $optionsHtml .= '<option value="' . e((string)$value) . '"' . ((string)$value === $selected ? ' selected' : '') . '>' . e((string)$label) . '</option>';
        }

        return '<div class="wc-dropdown" data-wc-dropdown>'
            . '<select' . self::attributes($selectAttributes) . '>' . $optionsHtml . '</select>'
            . '<button class="wc-dropdown__trigger" type="button" aria-haspopup="listbox" aria-expanded="false" hidden><span class="wc-dropdown__value"></span><span class="wc-dropdown__chevron" aria-hidden="true" uk-icon="chevron-down"></span></button>'
            . '<div class="wc-dropdown__list" role="listbox" hidden></div>'
            . '</div>';
    }

    /**
     * Verbindliche Checkbox-Komponente für neue Oberflächen.
     *
     * @param array<string, scalar|null|bool> $attributes
     */
    public static function checkbox(
        string $name,
        string $label,
        bool $checked = false,
        string $value = '1',
        string $help = '',
        array $attributes = []
    ): string {
        $id = (string)($attributes['id'] ?? ('wc-' . preg_replace('/[^a-z0-9\-_]+/i', '-', $name)));
        unset($attributes['id']);
        $inputAttributes = array_merge($attributes, [
            'class' => trim('wc-check__control ' . (string)($attributes['class'] ?? '')),
            'type' => 'checkbox',
            'id' => $id,
            'name' => $name,
            'value' => $value,
            'checked' => $checked,
        ]);
        $helpHtml = $help !== '' ? '<small>' . e($help) . '</small>' : '';
        return '<label class="wc-check" for="' . e($id) . '"><input' . self::attributes($inputAttributes) . '><span class="wc-check__text"><strong>' . e($label) . '</strong>' . $helpHtml . '</span></label>';
    }

    /**
     * Verbindliches Textfeld für neue Oberflächen.
     *
     * @param array<string, scalar|null|bool> $attributes
     */
    public static function textField(
        string $name,
        string $label,
        string $value = '',
        array $attributes = [],
        string $help = '',
        string $error = ''
    ): string {
        $id = (string)($attributes['id'] ?? ('wc-' . preg_replace('/[^a-z0-9\-_]+/i', '-', $name)));
        $required = !empty($attributes['required']);
        unset($attributes['id']);
        $inputAttributes = array_merge($attributes, [
            'class' => trim('wc-input ' . (string)($attributes['class'] ?? '')),
            'type' => (string)($attributes['type'] ?? 'text'),
            'id' => $id,
            'name' => $name,
            'value' => $value,
            'aria-invalid' => $error !== '' ? 'true' : null,
            'aria-describedby' => ($help !== '' || $error !== '') ? $id . '-message' : null,
        ]);
        $fieldClass = 'wc-field' . ($error !== '' ? ' wc-field--error' : '');
        $requiredHtml = $required ? ' <span class="wc-field__required" aria-hidden="true">*</span>' : '';
        $message = '';
        if ($error !== '') {
            $message = '<div class="wc-field__error" id="' . e($id) . '-message">' . e($error) . '</div>';
        } elseif ($help !== '') {
            $message = '<div class="wc-field__help" id="' . e($id) . '-message">' . e($help) . '</div>';
        }
        return '<div class="' . e($fieldClass) . '"><label class="wc-field__label" for="' . e($id) . '">' . e($label) . $requiredHtml . '</label><input' . self::attributes($inputAttributes) . '>' . $message . '</div>';
    }

    public static function badge(string $label, string $status = 'neutral', string $icon = ''): string
    {
        $allowed = ['success', 'warning', 'danger', 'info', 'neutral', 'primary'];
        if (!in_array($status, $allowed, true)) {
            $status = 'neutral';
        }
        $iconHtml = $icon !== '' ? '<span aria-hidden="true" uk-icon="icon: ' . e($icon) . '; ratio: .75"></span>' : '';
        return '<span class="wc-badge wc-badge--' . e($status) . '">' . $iconHtml . '<span>' . e($label) . '</span></span>';
    }

    /**
     * Kompaktes Aktions-Badge mit den global administrierten Ampelfarben.
     * Es kennzeichnet eine mögliche beziehungsweise ausgeführte Entscheidung,
     * ersetzt aber keinen vollwertigen Button für die primäre Seitenaktion.
     */
    public static function actionBadge(string $label, string $action = 'positive', string $icon = ''): string
    {
        $allowed = ['positive', 'review', 'negative', 'neutral'];
        if (!in_array($action, $allowed, true)) {
            $action = 'neutral';
        }
        $iconHtml = $icon !== '' ? '<span aria-hidden="true" uk-icon="icon: ' . e($icon) . '; ratio: .75"></span>' : '';
        return '<span class="wc-action-badge wc-action-badge--' . e($action) . '">' . $iconHtml . '<span>' . e($label) . '</span></span>';
    }

    public static function alert(string $message, string $status = 'info', string $title = ''): string
    {
        $allowed = ['success', 'warning', 'danger', 'info'];
        if (!in_array($status, $allowed, true)) {
            $status = 'info';
        }
        $icons = ['success' => 'check', 'warning' => 'warning', 'danger' => 'ban', 'info' => 'info'];
        $titleHtml = $title !== '' ? '<strong class="wc-alert__title">' . e($title) . '</strong>' : '';
        return '<div class="wc-alert wc-alert--' . e($status) . '" role="' . ($status === 'danger' ? 'alert' : 'status') . '"><span aria-hidden="true" uk-icon="' . e($icons[$status]) . '"></span><div>' . $titleHtml . e($message) . '</div></div>';
    }

    public static function emptyState(string $title, string $message = '', string $icon = 'database'): string
    {
        $messageHtml = $message !== '' ? '<div>' . e($message) . '</div>' : '';
        return '<div class="wc-empty"><span aria-hidden="true" uk-icon="icon: ' . e($icon) . '; ratio: 1.35"></span><div class="wc-empty__title">' . e($title) . '</div>' . $messageHtml . '</div>';
    }

    public static function statusLabel(string $status): string
    {
        return '<span class="uk-label w-badge-' . e($status) . '">' . e($status) . '</span>';
    }

    public static function cardStart(string $class = ''): void
    {
        echo '<div class="uk-card uk-card-default uk-card-body w-card ' . e($class) . '">';
    }

    public static function cardEnd(): void
    {
        echo '</div>';
    }
}
