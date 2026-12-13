<?php

declare(strict_types=1);

namespace SAEF\ActiveLights;

use InvalidArgumentException;

require_once __DIR__ . '/Switching.php';

final class Projection
{
    /** @return list<array<string, mixed>> */
    public static function catalogue(string $json): array
    {
        if (strlen($json) > 65536) {
            throw new InvalidArgumentException('Catalogue exceeds its size bound.');
        }
        $items = json_decode($json, true, 12, JSON_THROW_ON_ERROR);
        if (!is_array($items) || !array_is_list($items) || count($items) > 64) {
            throw new InvalidArgumentException('Expected at most 64 catalogue entries.');
        }
        $keys = $states = $owners = [];
        $memberCount = 0;
        foreach ($items as &$item) {
            if (!is_array($item) || array_diff(array_keys($item), ['key', 'label', 'room', 'allowOff', 'off', 'members', 'manualBatch'])) {
                throw new InvalidArgumentException('Invalid catalogue entry.');
            }
            $key = $item['key'] ?? null;
            if (!is_string($key) || $key === 'all' || !preg_match('/^[a-z][a-z0-9-]{0,47}$/D', $key) || isset($keys[$key])) {
                throw new InvalidArgumentException('Invalid or duplicate catalogue key.');
            }
            $keys[$key] = true;
            foreach (['label' => 120, 'room' => 80] as $field => $limit) {
                $text = $item[$field] ?? ($field === 'room' ? '' : null);
                if (!is_string($text) || strlen($text) > $limit || ($field === 'label' && trim($text) === '')) {
                    throw new InvalidArgumentException('Invalid catalogue label.');
                }
                $item[$field] = trim($text);
            }
            $item['allowOff'] ??= false;
            if (!is_bool($item['allowOff'])) {
                throw new InvalidArgumentException('allowOff must be Boolean.');
            }
            $item['off'] = Switching::binding($item['off'] ?? null);
            if ($item['off'] !== null) {
                $command = $item['off']['variableID'];
                if (isset($owners[$command])) {
                    throw new InvalidArgumentException('ControlLight endpoint belongs to another entry.');
                }
                $owners[$command] = $key;
            }
            $members = $item['members'] ?? null;
            if (!is_array($members) || !array_is_list($members) || count($members) < 1 || count($members) > 16) {
                throw new InvalidArgumentException('Expected 1..16 explicit members.');
            }
            foreach ($members as &$member) {
                if (
                    !is_array($member) || array_diff(array_keys($member), [
                    'stateVariableID', 'availabilityVariableID', 'availableValue',
                    'brightnessVariableID', 'freshnessVariableID', 'maxAgeSeconds', 'lightEstimateVariableID',
                    ])
                ) {
                    throw new InvalidArgumentException('Invalid member definition.');
                }
                $state = self::positiveID($member['stateVariableID'] ?? null);
                if (isset($states[$state])) {
                    throw new InvalidArgumentException('State references must be unique.');
                }
                $states[$state] = true;
                $member['stateVariableID'] = $state;
                foreach (['availabilityVariableID', 'brightnessVariableID', 'freshnessVariableID'] as $field) {
                    $member[$field] = isset($member[$field]) ? self::positiveID($member[$field]) : null;
                }
                if (array_key_exists('availableValue', $member)) {
                    if (!is_bool($member['availableValue']) || $member['availabilityVariableID'] === null) {
                        throw new InvalidArgumentException('Availability polarity needs a Boolean value and a source.');
                    }
                }
                // Omitted polarity keeps the legacy member shape and configuration revision.
                $age = $member['maxAgeSeconds'] ?? 0;
                if (!is_int($age) || $age < 0 || $age > 86400 || ($age > 0 && $member['freshnessVariableID'] === null)) {
                    throw new InvalidArgumentException('Freshness limits require an explicit update source.');
                }
                if (array_key_exists('lightEstimateVariableID', $member)) {
                    $estimate = self::positiveID($member['lightEstimateVariableID']);
                    if (($item['off']['contract']['operation'] ?? null) !== 'SUPPLY_OFF_V1'
                        || $estimate === $state || $member['availabilityVariableID'] === null || $age < 1) {
                        throw new InvalidArgumentException('A measured supply light requires an independent estimate, quality and freshness.');
                    }
                }
                $member['maxAgeSeconds'] = $age;
                if (++$memberCount > 128) {
                    throw new InvalidArgumentException('Catalogue exceeds 128 members.');
                }
            }
            unset($member);
            $item['members'] = $members;
        }
        unset($item);
        return $items;
    }

    public static function positiveID(mixed $id): int
    {
        if (!is_int($id) || $id <= 0) {
            throw new InvalidArgumentException('Expected a positive integer variable ID.');
        }
        return $id;
    }

    /** Separate the optional light estimate from the relay. Display only; never used by OFF confirmation. */
    public static function supplyDisplay(array $member, array $reading, callable $read): array
    {
        $reading['supplyState'] = $reading['state'];
        $reading['state'] = null;
        $reading['brightness'] = null;
        if (!isset($member['lightEstimateVariableID'])) {
            $reading['quality'] = 'unknown';
            return $reading;
        }
        if ($reading['quality'] === 'known') {
            $estimate = $read($member['lightEstimateVariableID']);
            if (($estimate['type'] ?? null) === 0 && is_bool($estimate['value'] ?? null)) {
                $reading['state'] = $estimate['value'];
            } else {
                $reading['quality'] = 'unknown';
            }
        }
        return $reading;
    }

    /** @param array<string, mixed> $member @param callable(int): array<string, mixed> $read
     * @return array<string, mixed>
     */
    public static function member(array $member, callable $read, int $now): array
    {
        $state = $read($member['stateVariableID']);
        $value = ($state['type'] ?? null) === 0 && is_bool($state['value'] ?? null) ? $state['value'] : null;
        $quality = $value === null ? 'unknown' : 'known';
        $availability = null;
        if ($member['availabilityVariableID'] !== null) {
            $available = $read($member['availabilityVariableID']);
            $availability = ($available['type'] ?? null) === 0 && is_bool($available['value'] ?? null)
                ? $available['value'] === ($member['availableValue'] ?? true) : null;
            if ($availability !== true) {
                $quality = $availability === false ? 'unavailable' : 'unknown';
            }
        }
        $freshAt = null;
        if ($member['maxAgeSeconds'] > 0) {
            $freshAt = $read($member['freshnessVariableID'])['updated'] ?? null;
            if (!is_int($freshAt) || $freshAt <= 0 || $freshAt > $now + 5) {
                $quality = 'unknown';
            } elseif ($quality === 'known' && $now - $freshAt > $member['maxAgeSeconds']) {
                $quality = 'stale';
            }
        }
        $brightness = null;
        if ($member['brightnessVariableID'] !== null) {
            $level = $read($member['brightnessVariableID']);
            if (
                ($level['type'] ?? null) === 1 && is_int($level['value'] ?? null)
                && $level['value'] >= 0 && $level['value'] <= 100
            ) {
                $brightness = $level['value'];
            }
        }
        return ['state' => $value, 'quality' => $quality, 'available' => $availability,
            'updated' => $state['updated'] ?? null, 'freshAt' => $freshAt,
            'maxAgeSeconds' => $member['maxAgeSeconds'], 'brightness' => $brightness];
    }
}
