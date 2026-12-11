<?php
declare(strict_types=1);

namespace ShopNiliya\Modules\AI;

/**
 * قرارداد ارائه‌دهنده هوش مصنوعی — هر سرویس‌دهنده‌ای (OpenAI، GLM و…) با پیاده‌سازی
 * این رابط و ثبت در AIManager به سیستم متصل می‌شود. کلیدها فقط سمت سرور.
 */
interface AIProviderInterface
{
    public function name(): string;

    /**
     * تولید متن با پرامپت و پارامترها.
     * @param array $options ['max_tokens' => int, 'system' => string, 'temperature' => float]
     * @throws \RuntimeException در صورت عدم پیکربندی یا خطای سرویس
     */
    public function generate(string $prompt, array $options = []): string;

    /** آیا این ارائه‌دهنده با پیکربندی فعلی قابل استفاده است؟ */
    public function isConfigured(): bool;
}
