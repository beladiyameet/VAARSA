<?php

declare(strict_types=1);

/**
 * Vaarsa Site Content CMS Module
 * Manages editable storefront copy, announcements, and contact information.
 */

function siteContentSchemaAvailable(mysqli $conn): bool
{
    static $available = null;
    if ($available !== null) {
        return $available;
    }

    $res = $conn->query("SHOW TABLES LIKE 'site_content'");
    $available = $res && $res->num_rows === 1;
    if ($res) {
        $res->free();
    }
    return $available;
}

$siteContentStaticCache = [];

function clearSiteContentCache(?string $key = null): void
{
    global $siteContentStaticCache;
    if ($key === null) {
        $siteContentStaticCache = [];
    } else {
        unset($siteContentStaticCache[$key]);
    }
}

/**
 * Retrieve a specific content value by its unique key.
 */
function getSiteContent(mysqli $conn, string $key, string $default = ''): string
{
    if (!siteContentSchemaAvailable($conn)) {
        return $default;
    }

    global $siteContentStaticCache;
    if (!is_array($siteContentStaticCache)) {
        $siteContentStaticCache = [];
    }
    if (isset($siteContentStaticCache[$key])) {
        return $siteContentStaticCache[$key];
    }

    $stmt = $conn->prepare('SELECT content_value FROM site_content WHERE content_key = ? LIMIT 1');
    $stmt->bind_param('s', $key);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $val = ($res !== null && isset($res['content_value'])) ? (string) $res['content_value'] : $default;
    $siteContentStaticCache[$key] = $val;
    return $val;
}

/**
 * Retrieve all content entries for a given section group ('home', 'about', 'contact', etc.).
 *
 * @return array<string, string> Key => Value map
 */
function getSiteContentSection(mysqli $conn, string $section): array
{
    if (!siteContentSchemaAvailable($conn)) {
        return [];
    }

    $stmt = $conn->prepare('SELECT content_key, content_value FROM site_content WHERE section_group = ?');
    $stmt->bind_param('s', $section);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $map = [];
    foreach ($rows as $r) {
        $map[$r['content_key']] = (string) $r['content_value'];
    }
    return $map;
}

/**
 * Update or insert a content item in the database.
 */
function setSiteContent(mysqli $conn, string $key, string $value, string $sectionGroup = 'general', string $label = ''): bool
{
    if (!siteContentSchemaAvailable($conn) || trim($key) === '') {
        return false;
    }

    $labelVal = $label !== '' ? $label : ucwords(str_replace('_', ' ', $key));

    $stmt = $conn->prepare(
        'INSERT INTO site_content (content_key, content_value, section_group, label, updated_at)
         VALUES (?, ?, ?, ?, NOW())
         ON DUPLICATE KEY UPDATE content_value = VALUES(content_value), updated_at = NOW()'
    );
    $stmt->bind_param('ssss', $key, $value, $sectionGroup, $labelVal);
    $ok = $stmt->execute();
    $stmt->close();

    clearSiteContentCache($key);
    return $ok;
}

/**
 * Update multiple content items in a single transaction.
 *
 * @param array<string, string> $items Key => Value map
 */
function setSiteContentBatch(mysqli $conn, array $items): bool
{
    if (!siteContentSchemaAvailable($conn) || empty($items)) {
        return false;
    }

    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare(
            'INSERT INTO site_content (content_key, content_value, label, updated_at)
             VALUES (?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE content_value = VALUES(content_value), updated_at = NOW()'
        );

        foreach ($items as $k => $v) {
            $keyStr = (string) $k;
            $valStr = (string) $v;
            $label = ucwords(str_replace('_', ' ', $keyStr));
            $stmt->bind_param('sss', $keyStr, $valStr, $label);
            $stmt->execute();
            clearSiteContentCache($keyStr);
        }
        $stmt->close();
        $conn->commit();
        return true;
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('Batch site content update failed: ' . $e->getMessage());
        return false;
    }
}

/**
 * Synchronize contact information with the legacy contact table for backwards compatibility.
 */
function syncContactLegacyTable(mysqli $conn, string $email, string $phone, string $address): bool
{
    $check = $conn->query("SELECT id FROM contact LIMIT 1");
    if ($check && $check->num_rows > 0) {
        $stmt = $conn->prepare("UPDATE contact SET email = ?, number = ?, address = ? WHERE id = 1");
        $stmt->bind_param('sss', $email, $phone, $address);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    } else {
        $stmt = $conn->prepare("INSERT INTO contact (id, email, number, address) VALUES (1, ?, ?, ?)");
        $stmt->bind_param('sss', $email, $phone, $address);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }
}
