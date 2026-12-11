<?php
declare(strict_types=1);

namespace ShopNiliya\Core;

/**
 * اعتبارسنجی سمت سرور — قوانین ساده با پیام‌های فارسی
 */
final class Validator
{
    private array $errors = [];

    public static function make(array $data): self
    {
        return new self($data);
    }

    private function __construct(private array $data) {}

    public function required(string $key, string $label): self
    {
        $v = $this->data[$key] ?? null;
        if ($v === null || (is_string($v) && trim($v) === '')) {
            $this->errors[$key] = "{$label} الزامی است.";
        }
        return $this;
    }

    public function string(string $key, string $label, int $max = 190, int $min = 0): self
    {
        $v = $this->data[$key] ?? null;
        if ($v === null) return $this;
        if (!is_string($v)) { $this->errors[$key] = "{$label} باید متن باشد."; return $this; }
        $len = mb_strlen(trim($v));
        if ($min && $len < $min) $this->errors[$key] = "{$label} حداقل {$min} نویسه باشد.";
        if ($len > $max)          $this->errors[$key] = "{$label} حداکثر {$max} نویسه باشد.";
        return $this;
    }

    public function mobile(string $key, string $label): self
    {
        $v = $this->data[$key] ?? null;
        if ($v === null || $v === '') return $this;
        $m = preg_match('/^09\d{9}$/', (string) $v);
        if (!$m) $this->errors[$key] = "{$label} باید شماره موبایل معتبر ایران باشد (مثال: 09123456789).";
        return $this;
    }

    public function int(string $key, string $label, int $min = PHP_INT_MIN, int $max = PHP_INT_MAX): self
    {
        $v = $this->data[$key] ?? null;
        if ($v === null || $v === '') return $this;
        if (!preg_match('/^-?\d+$/', (string) $v)) { $this->errors[$key] = "{$label} باید عدد صحیح باشد."; return $this; }
        $n = (int) $v;
        if ($n < $min || $n > $max) $this->errors[$key] = "{$label} باید بین {$min} و {$max} باشد.";
        return $this;
    }

    public function email(string $key, string $label): self
    {
        $v = $this->data[$key] ?? null;
        if ($v === null || $v === '') return $this;
        if (!filter_var((string) $v, FILTER_VALIDATE_EMAIL)) $this->errors[$key] = "{$label} معتبر نیست.";
        return $this;
    }

    public function in(string $key, string $label, array $allowed): self
    {
        $v = $this->data[$key] ?? null;
        if ($v === null || $v === '') return $this;
        if (!in_array((string) $v, $allowed, true)) $this->errors[$key] = "{$label} مقدار نامعتبر دارد.";
        return $this;
    }

    public function postalCode(string $key, string $label): self
    {
        $v = $this->data[$key] ?? null;
        if ($v === null || $v === '') return $this;
        if (!preg_match('/^\d{10}$/', (string) $v)) $this->errors[$key] = "{$label} باید ۱۰ رقم باشد.";
        return $this;
    }

    public function passwordStrength(string $key, string $label): self
    {
        $v = (string) ($this->data[$key] ?? '');
        if ($v === '') return $this;
        if (mb_strlen($v) < 8 || !preg_match('/[A-Za-z]/', $v) || !preg_match('/\d/', $v)) {
            $this->errors[$key] = "{$label} حداقل ۸ نویسه و شامل حرف و عدد باشد.";
        }
        return $this;
    }

    public function fails(): bool  { return $this->errors !== []; }
    public function errors(): array { return $this->errors; }

    public function fail(string $status = 422): never
    {
        Response::json(['ok' => false, 'error' => 'اطلاعات ارسالی معتبر نیست.', 'fields' => $this->errors], $status);
    }
}
