<?php

declare(strict_types=1);

namespace Milagu\Core\Content;

/**
 * Minimal pure-PHP JSON Schema validator for semantic theme blocks.
 * Supports: type, required, properties, additionalProperties, enum, minLength,
 * maxLength, pattern, minimum, maximum, items.
 */
final class BlockValidator
{
    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $schema
     * @return list<string> Validation errors (empty = valid).
     */
    public static function validate(mixed $data, array $schema, string $path = '$'): array
    {
        $errors = [];
        $type = $schema['type'] ?? null;

        if (is_string($type)) {
            $ok = match ($type) {
                'object' => is_array($data) && ($data === [] || array_is_list($data) === false),
                'array' => is_array($data) && array_is_list($data),
                'string' => is_string($data),
                'integer' => is_int($data),
                'number' => is_int($data) || is_float($data),
                'boolean' => is_bool($data),
                'null' => $data === null,
                default => true,
            };
            if (!$ok) {
                return ["{$path}: expected {$type}"];
            }
        }

        if (isset($schema['enum']) && is_array($schema['enum']) && !in_array($data, $schema['enum'], true)) {
            $errors[] = "{$path}: value not in allowed enum";
        }

        if (is_string($data)) {
            if (isset($schema['minLength']) && mb_strlen($data) < (int) $schema['minLength']) {
                $errors[] = "{$path}: shorter than minLength {$schema['minLength']}";
            }
            if (isset($schema['maxLength']) && mb_strlen($data) > (int) $schema['maxLength']) {
                $errors[] = "{$path}: longer than maxLength {$schema['maxLength']}";
            }
            if (isset($schema['pattern']) && is_string($schema['pattern'])) {
                $delimited = '/' . str_replace('/', '\\/', $schema['pattern']) . '/';
                if (@preg_match($delimited, $data) !== 1) {
                    $errors[] = "{$path}: does not match pattern";
                }
            }
        }

        if (is_int($data) || is_float($data)) {
            if (isset($schema['minimum']) && $data < $schema['minimum']) {
                $errors[] = "{$path}: below minimum {$schema['minimum']}";
            }
            if (isset($schema['maximum']) && $data > $schema['maximum']) {
                $errors[] = "{$path}: above maximum {$schema['maximum']}";
            }
        }

        if (is_array($data) && $type === 'object') {
            $required = is_array($schema['required'] ?? null) ? $schema['required'] : [];
            foreach ($required as $key) {
                if (is_string($key) && !array_key_exists($key, $data)) {
                    $errors[] = "{$path}.{$key}: required field missing";
                }
            }

            $props = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
            foreach ($props as $key => $subSchema) {
                if (array_key_exists($key, $data) && is_array($subSchema)) {
                    $errors = array_merge($errors, self::validate($data[$key], $subSchema, "{$path}.{$key}"));
                }
            }

            if (($schema['additionalProperties'] ?? true) === false) {
                foreach (array_keys($data) as $key) {
                    if (!array_key_exists($key, $props)) {
                        $errors[] = "{$path}.{$key}: unexpected property";
                    }
                }
            }
        }

        if (is_array($data) && $type === 'array' && isset($schema['items']) && is_array($schema['items'])) {
            foreach ($data as $i => $item) {
                $errors = array_merge($errors, self::validate($item, $schema['items'], "{$path}[{$i}]"));
            }
        }

        return $errors;
    }
}
