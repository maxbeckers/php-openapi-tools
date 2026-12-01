<?php

declare(strict_types=1);

namespace MaxBeckers\OpenApiTools\Document;

use Flow\JSONPath\RFC9535\StringLiteral;

final class OverlayGenerator
{
    public function generate(\stdClass $old, \stdClass $new): \stdClass
    {
        $actions = [];
        $this->diffObject($old, $new, '$', $actions);
        if ($actions === []) {
            $actions[] = (object) ['target' => '$', 'update' => new \stdClass()];
        }

        return (object) [
            'overlay' => '1.1.0',
            'info' => (object) ['title' => 'Generated overlay', 'version' => '1.0.0'],
            'actions' => $actions,
        ];
    }

    /** @param list<\stdClass> $actions */
    private function diffObject(\stdClass $old, \stdClass $new, string $path, array &$actions): void
    {
        $additions = new \stdClass();
        foreach (get_object_vars($old) as $key => $oldValue) {
            $key = (string) $key;
            $target = $path . StringLiteral::normalized($key);
            if (!property_exists($new, $key)) {
                $actions[] = (object) ['target' => $target, 'remove' => true];
                continue;
            }
            $newValue = $new->$key;
            if ($oldValue instanceof \stdClass && $newValue instanceof \stdClass) {
                $this->diffObject($oldValue, $newValue, $target, $actions);
            } elseif (!$this->equal($oldValue, $newValue)) {
                if (!is_array($oldValue) && !$oldValue instanceof \stdClass
                    && !is_array($newValue) && !$newValue instanceof \stdClass) {
                    $actions[] = (object) ['target' => $target, 'update' => $newValue];
                } else {
                    $actions[] = (object) ['target' => $target, 'remove' => true];
                    $additions->$key = $newValue;
                }
            }
        }
        foreach (get_object_vars($new) as $key => $value) {
            $key = (string) $key;
            if (!property_exists($old, $key)) {
                $additions->$key = $value;
            }
        }
        if (get_object_vars($additions) !== []) {
            $actions[] = (object) ['target' => $path, 'update' => $additions];
        }
    }

    private function equal(mixed $old, mixed $new): bool
    {
        if ($old instanceof \stdClass && $new instanceof \stdClass) {
            $oldProperties = get_object_vars($old);
            if (count($oldProperties) !== count(get_object_vars($new))) {
                return false;
            }
            foreach ($oldProperties as $key => $value) {
                if (!property_exists($new, (string) $key) || !$this->equal($value, $new->{(string) $key})) {
                    return false;
                }
            }

            return true;
        }
        if (is_array($old) && is_array($new)) {
            if (count($old) !== count($new)) {
                return false;
            }
            foreach ($old as $index => $value) {
                if (!array_key_exists($index, $new) || !$this->equal($value, $new[$index])) {
                    return false;
                }
            }

            return true;
        }

        return $old === $new;
    }
}
