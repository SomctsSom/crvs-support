<?php
declare(strict_types=1);

namespace App\Core;

/** Small form validator. Collects messages per field. */
final class Validator
{
    public array $errors = [];

    public function __construct(private array $data)
    {
    }

    public function value(string $field): string
    {
        $v = $this->data[$field] ?? '';
        return is_string($v) ? trim($v) : '';
    }

    public function required(string $field, string $label): self
    {
        if ($this->value($field) === '') {
            $this->errors[$field] = "{$label} is required.";
        }
        return $this;
    }

    public function max(string $field, int $len, string $label): self
    {
        if (mb_strlen($this->value($field)) > $len) {
            $this->errors[$field] = "{$label} must be {$len} characters or fewer.";
        }
        return $this;
    }

    public function in(string $field, array $allowed, string $label, bool $optional = false): self
    {
        $v = $this->value($field);
        if (($v !== '' || !$optional) && !in_array($v, $allowed, true)) {
            $this->errors[$field] = "Choose a valid {$label}.";
        }
        return $this;
    }

    public function date(string $field, string $label, bool $optional = true): self
    {
        $v = $this->value($field);
        if ($v === '' ? !$optional : !is_valid_date($v)) {
            $this->errors[$field] = "{$label} must be a valid date.";
        }
        return $this;
    }

    public function datetime(string $field, string $label, bool $optional = true): self
    {
        $v = $this->value($field);
        if ($v === '' ? !$optional : parse_dt($v) === null) {
            $this->errors[$field] = "{$label} must be a valid date and time.";
        }
        return $this;
    }

    public function int(string $field, string $label, bool $optional = true, int $min = 0, int $max = PHP_INT_MAX): self
    {
        $v = $this->value($field);
        if ($v === '') {
            if (!$optional) {
                $this->errors[$field] = "{$label} is required.";
            }
            return $this;
        }
        if (!preg_match('/^\d+$/', $v) || (int) $v < $min || (int) $v > $max) {
            $this->errors[$field] = "{$label} must be a whole number between {$min} and {$max}.";
        }
        return $this;
    }

    /** id must exist in $table (and be active when the column exists). */
    public function exists(string $field, string $table, string $label, bool $optional = true): self
    {
        $v = $this->value($field);
        if ($v === '') {
            if (!$optional) {
                $this->errors[$field] = "{$label} is required.";
            }
            return $this;
        }
        if (!in_array($table, ['users', 'units', 'districts', 'departments', 'categories', 'roles', 'reports', 'tickets'], true)
            || !ctype_digit($v) || !Database::value("SELECT 1 FROM `{$table}` WHERE id = ?", [(int) $v])) {
            $this->errors[$field] = "Choose a valid {$label}.";
        }
        return $this;
    }

    public function add(string $field, string $message): self
    {
        $this->errors[$field] = $message;
        return $this;
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    /** Flash errors and the input, then redirect back to the form. */
    public function failRedirect(string $path, array $query = []): never
    {
        remember_input($this->data);
        $_SESSION['_errors'] = $this->errors;
        flash('error', 'Check the highlighted fields.');
        redirect($path, $query);
    }
}
