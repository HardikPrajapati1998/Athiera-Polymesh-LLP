<?php

namespace App\Modules\ERP\Support;

/**
 * Field definition builders for the ERP resource catalog.
 *
 * Every field is a plain array so the catalog can be serialised straight to the frontend as form metadata.
 */
final class Field
{
    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    public static function make(string $name, string $label, string $type, bool $required, array $extra = []): array
    {
        return ['name' => $name, 'label' => $label, 'type' => $type, 'required' => $required] + $extra;
    }

    /** @return array<string, mixed> */
    public static function text(string $name, string $label, bool $required = false, int $max = 190, bool $unique = false, bool $upper = false): array
    {
        return self::make($name, $label, 'text', $required, ['max' => $max, 'unique' => $unique, 'upper' => $upper]);
    }

    /** @return array<string, mixed> */
    public static function textarea(string $name, string $label, bool $required = false): array
    {
        return self::make($name, $label, 'textarea', $required, ['max' => 3000, 'wide' => true]);
    }

    /** @return array<string, mixed> */
    public static function number(string $name, string $label, bool $required = false, ?float $min = 0, ?float $max = null, string $step = 'any'): array
    {
        return self::make($name, $label, 'number', $required, ['min' => $min, 'max' => $max, 'step' => $step]);
    }

    /** @return array<string, mixed> */
    public static function integer(string $name, string $label, bool $required = false, ?int $min = 0, ?int $max = null): array
    {
        return self::make($name, $label, 'integer', $required, ['min' => $min, 'max' => $max]);
    }

    /** @return array<string, mixed> */
    public static function date(string $name, string $label, bool $required = false): array
    {
        return self::make($name, $label, 'date', $required);
    }

    /** @return array<string, mixed> */
    public static function datetime(string $name, string $label, bool $required = false): array
    {
        return self::make($name, $label, 'datetime-local', $required);
    }

    /**
     * @param  list<string>  $choices
     * @return array<string, mixed>
     */
    public static function select(string $name, string $label, array $choices, bool $required = false, ?string $default = null): array
    {
        return self::make($name, $label, 'select', $required, ['choices' => $choices, 'default' => $default]);
    }

    /** @return array<string, mixed> */
    public static function lookup(string $name, string $label, string $resource, bool $required = false): array
    {
        return self::make($name, $label, 'lookup', $required, ['lookup' => $resource]);
    }

    /** @return array<string, mixed> */
    public static function checkbox(string $name, string $label, bool $default = false): array
    {
        return self::make($name, $label, 'checkbox', false, ['default' => $default]);
    }

    /** @return array<string, mixed> */
    public static function json(string $name, string $label): array
    {
        return self::make($name, $label, 'json', false, ['hidden' => true]);
    }

    /**
     * Marks a field as system managed: shown in lists, never accepted from clients.
     *
     * @param  array<string, mixed>  $field
     * @return array<string, mixed>
     */
    public static function readonly(array $field): array
    {
        return $field + ['readonly' => true] + ['required' => false];
    }
}
