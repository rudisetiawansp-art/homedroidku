<?php

declare(strict_types=1);

namespace App\Core;

final class Validator
{
    /** @var array<string, string> */
    private array $errors = [];

    public function required(string $field, string $value, string $label): self
    {
        if (trim($value) === '') {
            $this->errors[$field] = "{$label} wajib diisi.";
        }
        return $this;
    }

    public function maxLength(string $field, string $value, int $max, string $label): self
    {
        if (!isset($this->errors[$field]) && mb_strlen($value) > $max) {
            $this->errors[$field] = "{$label} maksimal {$max} karakter.";
        }
        return $this;
    }

    public function minLength(string $field, string $value, int $min, string $label): self
    {
        if (!isset($this->errors[$field]) && mb_strlen($value) < $min) {
            $this->errors[$field] = "{$label} minimal {$min} karakter.";
        }
        return $this;
    }

    /**
     * @param list<string> $allowed
     */
    public function inList(string $field, string $value, array $allowed, string $label): self
    {
        if (!isset($this->errors[$field]) && !in_array($value, $allowed, true)) {
            $this->errors[$field] = "{$label} tidak valid.";
        }
        return $this;
    }

    public function username(string $field, string $value): self
    {
        if (!isset($this->errors[$field]) && preg_match('/^[a-zA-Z0-9._-]{3,32}$/', $value) !== 1) {
            $this->errors[$field] = 'Username harus 3–32 karakter (huruf, angka, titik, garis bawah, atau tanda hubung).';
        }
        return $this;
    }

    public function addError(string $field, string $message): self
    {
        if (!isset($this->errors[$field])) {
            $this->errors[$field] = $message;
        }
        return $this;
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    /**
     * @return array<string, string>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    public function firstError(): ?string
    {
        return $this->errors === [] ? null : reset($this->errors);
    }
}
