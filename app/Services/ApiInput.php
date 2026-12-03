<?php
declare(strict_types=1);

namespace App\Services;

/** Validation of JSON sent to the API. Pure: returns clean data or a message for the caller. */
final class ApiInput
{
    private const ALLOWED = ['email', 'first_name', 'last_name', 'phone', 'company', 'custom_fields', 'groups'];
    private const LIMITS = ['first_name' => 100, 'last_name' => 100, 'phone' => 40, 'company' => 150];
    private const RESERVED = ['email', 'first_name', 'last_name', 'phone', 'company', 'full_name', 'unsubscribe_url'];

    /**
     * @param array<mixed> $in decoded JSON object
     * @return array{0:?array{email:string,fields:array<string,?string>,custom:?array<string,?string>,groups:array<int,int|string>},1:?string} [clean, error]
     */
    public static function contact(array $in): array
    {
        if (array_is_list($in) && $in !== []) {
            return [null, 'Send a JSON object, not a list.'];
        }
        foreach (array_keys($in) as $k) {
            if (!in_array($k, self::ALLOWED, true)) {
                return [null, "Unknown field \"{$k}\". Allowed: " . implode(', ', self::ALLOWED) . '.'];
            }
        }
        $email = $in['email'] ?? null;
        if (!is_string($email) || trim($email) === '') {
            return [null, 'The "email" field is required.'];
        }
        $email = strtolower(trim($email));
        if (strlen($email) > 190 || !MimeMessage::isValidEmail($email)) {
            return [null, 'The "email" address is not valid.'];
        }

        $fields = [];
        foreach (self::LIMITS as $f => $max) {
            if (!array_key_exists($f, $in)) {
                continue;
            }
            $v = $in[$f];
            if ($v === null) {
                $fields[$f] = null;
                continue;
            }
            if (!is_string($v)) {
                return [null, "\"{$f}\" must be text or null."];
            }
            $v = trim($v);
            if (preg_match('/[\x00-\x1F\x7F]/', $v)) {
                return [null, "\"{$f}\" contains control characters."];
            }
            if (mb_strlen($v) > $max) {
                return [null, "\"{$f}\" is too long (maximum {$max} characters)."];
            }
            $fields[$f] = $v !== '' ? $v : null;
        }

        $custom = null;
        if (array_key_exists('custom_fields', $in)) {
            $cf = $in['custom_fields'];
            if (!is_array($cf) || ($cf !== [] && array_is_list($cf))) {
                return [null, '"custom_fields" must be an object like {"city":"Lagos"}.'];
            }
            if (count($cf) > 20) {
                return [null, 'At most 20 custom fields.'];
            }
            $custom = [];
            foreach ($cf as $k => $v) {
                $key = strtolower((string) $k);
                if (!preg_match('/^[a-z][a-z0-9_]{0,39}$/', $key) || in_array($key, self::RESERVED, true)) {
                    return [null, "Custom field name \"{$k}\" is not allowed (letters, numbers, underscore; not a built-in name)."];
                }
                if ($v === null) {
                    $custom[$key] = null; // remove
                    continue;
                }
                if (!is_scalar($v)) {
                    return [null, "Custom field \"{$k}\" must be text, a number, true/false or null."];
                }
                $v = is_bool($v) ? ($v ? 'true' : 'false') : (string) $v;
                if (mb_strlen($v) > 255 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $v)) {
                    return [null, "Custom field \"{$k}\" is too long or contains control characters."];
                }
                $custom[$key] = $v;
            }
        }

        $groups = [];
        if (array_key_exists('groups', $in)) {
            if (!is_array($in['groups']) || !array_is_list($in['groups'])) {
                return [null, '"groups" must be a list of group ids or names.'];
            }
            if (count($in['groups']) > 20) {
                return [null, 'At most 20 groups per request.'];
            }
            foreach ($in['groups'] as $g) {
                if (is_int($g) && $g > 0) {
                    $groups[] = $g;
                } elseif (is_string($g) && trim($g) !== '' && mb_strlen($g) <= 100) {
                    $groups[] = trim($g);
                } else {
                    return [null, '"groups" can only contain group ids (numbers) or group names (text).'];
                }
            }
        }
        return [['email' => $email, 'fields' => $fields, 'custom' => $custom, 'groups' => array_values(array_unique($groups, SORT_REGULAR))], null];
    }

    /** UTC "Y-m-d H:i:s" -> ISO 8601 "2026-11-26T09:00:00Z" (null stays null). */
    public static function iso(?string $utc): ?string
    {
        if ($utc === null || $utc === '' || ($t = strtotime($utc . ' UTC')) === false) {
            return null;
        }
        return gmdate('Y-m-d\TH:i:s\Z', $t);
    }
}
