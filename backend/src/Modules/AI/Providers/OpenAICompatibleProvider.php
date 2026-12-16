<?php
declare(strict_types=1);

namespace ShopNiliya\Modules\AI\Providers;

use ShopNiliya\Config\Config;
use ShopNiliya\Modules\AI\AIProviderInterface;

/**
 * ارائه‌دهنده سازگار با OpenAI Chat Completions (شامل GLM و سرویس‌های مشابه).
 * پیکربندی از .env: AI_API_BASE، AI_API_KEY، AI_MODEL
 * تا زمانی که کلید تنظیم نشده باشد isConfigured() = false و سرویس فعال نمی‌شود.
 */
final class OpenAICompatibleProvider implements AIProviderInterface
{
    public function name(): string
    {
        return 'openai-compatible';
    }

    private function setting(string $key, string $fallback = ''): string
    {
        return trim((string) \ShopNiliya\Services\SettingRepository::get($key, $fallback));
    }

    private function base(): string
    {
        $fromPanel = $this->setting('ai_api_base');
        return rtrim($fromPanel !== '' ? $fromPanel : (string) Config::get('AI_API_BASE', 'https://api.openai.com/v1'), '/');
    }

    /** کلید فقط از SecretStore (رمزنگاری‌شده در دیتابیس) یا env سرور خوانده می‌شود — هرگز از فرانت‌اند. */
    private function key(): string
    {
        $stored = $this->setting('ai_api_key');
        if ($stored !== '') {
            try {
                return str_starts_with($stored, 'enc:v1:') ? \ShopNiliya\Services\SecretStore::decrypt($stored) : $stored;
            } catch (\Throwable) {
                return '';
            }
        }
        return (string) (Config::get('AI_API_KEY') ?? '');
    }

    private function model(): string
    {
        $fromPanel = $this->setting('ai_model');
        return $fromPanel !== '' ? $fromPanel : (string) (Config::get('AI_MODEL') ?? 'gpt-4o-mini');
    }

    public function isConfigured(): bool
    {
        return $this->key() !== '';
    }

    public function generate(string $prompt, array $options = []): string
    {
        if (!$this->isConfigured()) {
            throw new \RuntimeException('سرویس هوش مصنوعی پیکربندی نشده است (AI_API_KEY در تنظیمات سرور).');
        }
        $payload = json_encode([
            'model' => $options['model'] ?? $this->model(),
            'messages' => [
                ['role' => 'system', 'content' => $options['system'] ?? 'تو دستیار فروشگاه محصولات آرایشی و بهداشتی نیلیا شاپ هستی و فارسی طبیعی می‌نویسی.'],
                ['role' => 'user', 'content' => $prompt],
            ],
            'max_tokens' => $options['max_tokens'] ?? 600,
            'temperature' => $options['temperature'] ?? 0.7,
        ], JSON_UNESCAPED_UNICODE);

        $ch = curl_init($this->base() . '/chat/completions');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->key(),
            ],
            CURLOPT_TIMEOUT => 60,
        ]);
        $res = curl_exec($ch);
        $errno = curl_errno($ch);
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($res === false || $errno !== 0) {
            throw new \RuntimeException('ارتباط با سرویس هوش مصنوعی برقرار نشد.');
        }
        if ($status !== 200) {
            throw new \RuntimeException('سرویس هوش مصنوعی پاسخ نامعتبر داد (کد ' . $status . ').');
        }
        $json = json_decode((string) $res, true);
        $text = $json['choices'][0]['message']['content'] ?? null;
        if (!is_string($text) || $text === '') {
            throw new \RuntimeException('پاسخ هوش مصنوعی خالی بود.');
        }
        return trim($text);
    }
}
