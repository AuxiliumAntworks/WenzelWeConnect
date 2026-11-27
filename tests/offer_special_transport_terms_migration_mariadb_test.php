<?php
declare(strict_types=1);

// Nutzerauftrag 26.11.2026: Migration 563 (ergänzende Offert- und Übernahmebedingungen für Projekt- u. Sondertransporte)
// gegen die isolierte MariaDB. Nutzt nur den Socket aus tools/local-test/mariadb.sh, legt eine Zufallsdatenbank an
// und löscht sie wieder. Tabellendefinitionen entsprechen dem Produktivstand vom 26.11.2026.
require dirname(__DIR__).'/app/bootstrap.php';

use App\Services\OfferServiceGroupPolicy as Policy;

$socket = getenv('WECONNECT_TEST_MARIADB_SOCKET') ?: '/private/tmp/weconnect-mariadb-'.posix_getuid().'/mysql.sock';
if (!file_exists($socket)) { fwrite(STDERR, "MariaDB-Testinstanz fehlt: $socket\n"); exit(1); }
$pdo = new PDO('mysql:unix_socket='.$socket.';charset=utf8mb4', get_current_user(), '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$db = 'wc_spterms_'.bin2hex(random_bytes(4));
$pdo->exec("CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$failures = 0;
$check = static function (bool $ok, string $label) use (&$failures): void { if (!$ok) { $failures++; fwrite(STDERR, "FAIL: $label\n"); } };
$code = 'custom.text.offert_uebernahmebedingungen_sondertransporte';
try {
    $pdo->exec("USE `$db`");
    $pdo->exec("CREATE TABLE offer_block_categories (id int(10) unsigned NOT NULL AUTO_INCREMENT, code varchar(80) NOT NULL,
        name varchar(150) NOT NULL, description text DEFAULT NULL, icon varchar(80) DEFAULT NULL, color varchar(20) DEFAULT NULL,
        sort_order int(10) unsigned NOT NULL DEFAULT 100, is_active tinyint(1) NOT NULL DEFAULT 1,
        is_required_offer tinyint(1) NOT NULL DEFAULT 0, is_required_pdf tinyint(1) NOT NULL DEFAULT 0,
        is_validation_relevant tinyint(1) NOT NULL DEFAULT 1, created_at datetime NOT NULL, updated_at datetime NOT NULL,
        PRIMARY KEY (id), UNIQUE KEY code (code)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE offer_blocks (id int(10) unsigned NOT NULL AUTO_INCREMENT, category_id int(10) unsigned NOT NULL,
        code varchar(100) NOT NULL, name varchar(180) NOT NULL, description text DEFAULT NULL,
        block_type varchar(40) NOT NULL DEFAULT 'custom', group_code varchar(80) DEFAULT NULL,
        structure_area_key varchar(80) DEFAULT NULL, sector_code varchar(40) DEFAULT NULL,
        default_display_number varchar(40) DEFAULT NULL, default_page_break_before tinyint(1) NOT NULL DEFAULT 0,
        default_page_break_after tinyint(1) NOT NULL DEFAULT 0, default_title varchar(220) DEFAULT NULL,
        default_content mediumtext DEFAULT NULL,
        default_text_align enum('left','justify','center','right') NOT NULL DEFAULT 'left',
        default_data_json longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(default_data_json)),
        config_json longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(config_json)),
        is_required tinyint(1) NOT NULL DEFAULT 0, is_repeatable tinyint(1) NOT NULL DEFAULT 1,
        sort_order int(10) unsigned NOT NULL DEFAULT 100, is_active tinyint(1) NOT NULL DEFAULT 1,
        created_by int(10) unsigned DEFAULT NULL, updated_by int(10) unsigned DEFAULT NULL,
        created_at datetime NOT NULL, updated_at datetime NOT NULL, deleted_at datetime DEFAULT NULL,
        deleted_by int(10) unsigned DEFAULT NULL, service_group_kinds text DEFAULT NULL, service_group_terms tinyint(1) DEFAULT NULL,
        PRIMARY KEY (id), UNIQUE KEY code (code),
        CONSTRAINT fk_offer_blocks_category FOREIGN KEY (category_id) REFERENCES offer_block_categories (id))
        ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE offer_block_sector_map (id int(10) unsigned NOT NULL AUTO_INCREMENT, block_id int(10) unsigned NOT NULL,
        sector_code varchar(40) NOT NULL, sort_order int(10) unsigned NOT NULL DEFAULT 100, created_at datetime DEFAULT NULL,
        updated_at datetime DEFAULT NULL, PRIMARY KEY (id), UNIQUE KEY uq_offer_block_sector_map (block_id, sector_code))
        ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("INSERT INTO offer_block_categories (id, code, name, sort_order, created_at, updated_at) VALUES
        (1,'cover','Deckblatt',10,NOW(),NOW()), (4,'terms','Bedingungen',90,NOW(),NOW())");
    $pdo->exec("INSERT INTO offer_blocks (category_id, code, name, block_type, group_code, structure_area_key, sector_code,
        default_content, default_data_json, config_json, created_at, updated_at)
        VALUES (4,'terms.conditions','Offert- und Übernahmebedingungen','terms','terms','terms','general','unverändert','{\"a\":1}',
        '{\"central\": true}','2026-11-06 09:09:26','2026-11-06 09:09:26')");

    $sql = (string)file_get_contents(dirname(__DIR__).'/_database/migrations/563_offer_special_transport_terms_block.sql');
    $pdo->exec($sql);
    $row = $pdo->query("SELECT * FROM offer_blocks WHERE code=".$pdo->quote($code))->fetch();
    $check(is_array($row), 'block created');
    $check((int)$row['category_id'] === 4 && $row['block_type'] === 'content' && $row['group_code'] === 'terms'
        && $row['structure_area_key'] === 'terms' && $row['sector_code'] === 'road', 'terms area like sea freight terms');
    $check($row['name'] === 'Ergänzende Offert- und Übernahmebedingungen für Projekt- u. Sondertransporte', 'name');
    $check($row['default_title'] === 'Offert- und Übernahmebedingungen Projekt- u. Sondertransporte', 'title');
    $check($row['default_text_align'] === 'justify' && (int)$row['is_active'] === 1 && (int)$row['is_required'] === 0, 'flags');
    $check(json_decode((string)$row['config_json'], true) === ['editor' => 'free_text'], 'free text editor');
    $data = json_decode((string)$row['default_data_json'], true);
    $check(is_array($data) && $data['loaded_from_block'] === true && $data['text_align'] === 'justify', 'data json');

    // Leistungsart und Bedingungskennzeichen wirken über die vorhandene Policy
    $check(Policy::kinds($row) === ['special_transport'], 'bound to special transport kind');
    $check(Policy::terms($row) === true, 'marked as group terms');
    $allowed = true; try { Policy::assertAssignment($row, 'special_transport'); } catch (DomainException) { $allowed = false; }
    $check($allowed, 'assignable to special transport group');
    $denied = false; try { Policy::assertAssignment($row, 'sea'); } catch (DomainException) { $denied = true; }
    $check($denied, 'not assignable to sea group');

    // Inhalt: 25 nummerierte Punkte, Word-Text mit den freigegebenen Korrekturen
    $content = json_decode((string)$row['default_content'], true);
    $list = $content['blocks'][0] ?? [];
    $check(count($content['blocks']) === 1 && $list['type'] === 'list' && $list['data']['style'] === 'ordered', 'ordered list');
    $items = array_map(static fn(array $i): string => html_entity_decode($i['content'], ENT_QUOTES, 'UTF-8'), $list['data']['items']);
    $check(count($items) === 25, '25 items');
    $check($items[0] === 'Die Abtretung oder Verpfändung von Forderungen gegen uns ist unzulässig.', 'first item');
    $check($items[24] === 'Dieser Vertrag unterliegt österreichischem Recht (mit Ausschluss der Bestimmungen des IPR).', 'last item');
    $all = implode("\n", $items);
    foreach (['Das vereinbarte Entgelt setzt', 'Auskünfte über den Transportverlauf', 'Eine Transport- und Lagerversicherung'] as $omitted) {
        $check(!str_contains($all, $omitted), 'omitted (in terms.conditions): '.$omitted);
    }
    foreach (['Zum Zeitpunkt der Offerterstellung', 'der 50 % einer üblichen', 'an jede am Frachtbrief angegebenen Empfangsort',
        'verladen werden, der – ungestörte', 'vorausgesetzt – dem Frachtführer', '(AÖSp) in der',
        'Verpackung des Gutes fallen, sofern sie nicht ausdrücklich als inkludierte Leistung angeführt sind, in den Verantwortungsbereich'] as $fixed) {
        $check(str_contains($all, $fixed), 'correction: '.$fixed);
    }
    $check(!str_contains($all, 'ausnahmslos'), 'no contradicting "ausnahmslos"');
    $html = editorjs_html((string)$row['default_content']);
    $check(str_contains($html, '<ol') && substr_count($html, '<li') === 25, 'renders as ordered list');

    $map = $pdo->query("SELECT sector_code FROM offer_block_sector_map WHERE block_id=".(int)$row['id'])->fetchAll(PDO::FETCH_COLUMN);
    $check($map === ['road'], 'sector road');
    $other = $pdo->query("SELECT default_content, default_data_json, updated_at FROM offer_blocks WHERE code='terms.conditions'")->fetch();
    $check($other['default_content'] === 'unverändert' && $other['default_data_json'] === '{"a":1}'
        && $other['updated_at'] === '2026-11-06 09:09:26', 'terms.conditions untouched');

    // Wiederholung: keine Dubletten, spätere Pflege bleibt erhalten
    $pdo->exec("UPDATE offer_blocks SET default_title='gepflegt' WHERE code=".$pdo->quote($code));
    $pdo->exec($sql);
    $check((int)$pdo->query("SELECT COUNT(*) FROM offer_blocks WHERE code=".$pdo->quote($code))->fetchColumn() === 1, 'rerun no duplicate');
    $check($pdo->query("SELECT default_title FROM offer_blocks WHERE code=".$pdo->quote($code))->fetchColumn() === 'gepflegt', 'rerun keeps maintenance');
    $check((int)$pdo->query("SELECT COUNT(*) FROM offer_block_sector_map")->fetchColumn() === 1, 'rerun no duplicate sector');
} finally {
    $pdo->exec("DROP DATABASE IF EXISTS `$db`");
}
if ($failures) { fwrite(STDERR, "$failures failure(s)\n"); exit(1); }
echo "offer_special_transport_terms_migration_mariadb_test: OK\n";
