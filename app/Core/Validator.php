<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Exceptions\ValidationException;

final class Validator
{
    /** @var array<string, list<string>> */
    private array $errors = [];

    /**
     * @param array<string, mixed> $data
     * @param array<string, string|list<string>> $rules
     */
    public function __construct(
        private readonly array $data,
        private readonly array $rules
    ) {
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string|list<string>> $rules
     */
    public static function make(array $data, array $rules): self
    {
        return new self($data, $rules);
    }

    public function validate(): array
    {
        foreach ($this->rules as $field => $ruleSet) {
            $rules = is_array($ruleSet) ? $ruleSet : explode('|', $ruleSet);
            $value = $this->data[$field] ?? null;

            foreach ($rules as $rule) {
                $this->applyRule($field, $value, trim((string) $rule));
            }
        }

        if ($this->errors !== []) {
            throw new ValidationException($this->errors);
        }

        return $this->validated();
    }

    public function fails(): bool
    {
        try {
            $this->validate();
            return false;
        } catch (ValidationException) {
            return true;
        }
    }

    /** @return array<string, list<string>> */
    public function errors(): array
    {
        return $this->errors;
    }

    /** @return array<string, mixed> */
    public function validated(): array
    {
        $validated = [];
        foreach (array_keys($this->rules) as $field) {
            if (array_key_exists($field, $this->data)) {
                $validated[$field] = $this->data[$field];
            }
        }

        return $validated;
    }

    private function applyRule(string $field, mixed $value, string $rule): void
    {
        if ($rule === '') {
            return;
        }

        [$name, $parameter] = array_pad(explode(':', $rule, 2), 2, null);
        $label = $field;
        $isEmpty = $value === null || $value === '';

        if ($name !== 'required' && $isEmpty) {
            return;
        }

        $ok = match ($name) {
            'required' => !$isEmpty && $value !== [],
            'string' => is_string($value),
            'integer' => filter_var($value, FILTER_VALIDATE_INT) !== false,
            'numeric' => is_numeric($value),
            'email' => is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
            'boolean' => in_array($value, [true, false, 0, 1, '0', '1', 'true', 'false'], true),
            'min' => $this->size($value) >= (int) $parameter,
            'max' => $this->size($value) <= (int) $parameter,
            'in' => in_array((string) $value, explode(',', (string) $parameter), true),
            'alpha_dash' => is_string($value) && preg_match('/^[A-Za-z0-9_-]+$/', $value) === 1,
            'date' => is_string($value) && strtotime($value) !== false,
            'confirmed' => ($this->data[$field . '_confirmation'] ?? null) === $value,
            default => true,
        };

        if (!$ok) {
            $this->errors[$field][] = $this->message($label, $name, $parameter);
        }
    }

    private function size(mixed $value): int
    {
        if (is_numeric($value) && !is_string($value)) {
            return (int) $value;
        }

        if (is_string($value) || is_array($value)) {
            return is_array($value) ? count($value) : mb_strlen($value);
        }

        return 0;
    }

    private function message(string $field, string $rule, ?string $parameter): string
    {
        return match ($rule) {
            'required' => "Kolom {$field} wajib diisi.",
            'string' => "Kolom {$field} harus berupa teks.",
            'integer' => "Kolom {$field} harus berupa bilangan bulat.",
            'numeric' => "Kolom {$field} harus berupa angka.",
            'email' => "Kolom {$field} harus berupa alamat email yang valid.",
            'boolean' => "Kolom {$field} harus bernilai benar atau salah.",
            'min' => "Kolom {$field} minimal {$parameter} karakter atau nilai.",
            'max' => "Kolom {$field} maksimal {$parameter} karakter atau nilai.",
            'in' => "Kolom {$field} berisi nilai yang tidak diizinkan.",
            'alpha_dash' => "Kolom {$field} hanya boleh berisi huruf, angka, strip, dan garis bawah.",
            'date' => "Kolom {$field} harus berupa tanggal yang valid.",
            'confirmed' => "Konfirmasi kolom {$field} tidak cocok.",
            default => "Kolom {$field} tidak valid.",
        };
    }
}
