<?php
declare(strict_types=1);

namespace ShopNiliya\Modules\AI;

use ShopNiliya\Modules\AI\Providers\OpenAICompatibleProvider;

/**
 * مدیریت ارائه‌دهندگان هوش مصنوعی و پرامپت‌های آماده فروشگاه.
 * اقدامات: توضیح محصول، پیشنهاد SEO، پیشنهاد دسته‌بندی، پیش‌نویس وبلاگ، پاسخ به مشتری.
 */
final class AIManager
{
    private static array $providers = [
        'openai-compatible' => OpenAICompatibleProvider::class,
    ];

    public static function provider(?string $name = null): AIProviderInterface
    {
        $name ??= (string) \ShopNiliya\Services\SettingRepository::get('ai_provider', 'openai-compatible');
        $class = self::$providers[$name] ?? null;
        if ($class === null) {
            throw new \RuntimeException('ارائه‌دهنده هوش مصنوعی شناخته‌شده نیست.');
        }
        return new $class();
    }

    /** FIX-067 — قابلیت باید از پنل فعال شده باشد (ai_enabled=1) و کلید تنظیم شده باشد. */
    public static function isEnabled(): bool
    {
        return \ShopNiliya\Services\SettingRepository::get('ai_enabled', '0') === '1';
    }

    public static function isReady(): bool
    {
        if (!self::isEnabled()) return false;
        try {
            return self::provider()->isConfigured();
        } catch (\Throwable) {
            return false;
        }
    }

    /** اطلاعات وضعیت برای پنل (بدون افشای کلید) */
    public static function statusInfo(): array
    {
        $provider = null;
        $configured = false;
        try {
            $provider = self::provider();
            $configured = $provider->isConfigured();
        } catch (\Throwable) {
        }
        $keySet = \ShopNiliya\Services\SettingRepository::get('ai_api_key', '') !== ''
            || (string) (\ShopNiliya\Config\Config::get('AI_API_KEY') ?? '') !== '';
        return [
            'enabled'     => self::isEnabled(),
            'ai_ready'    => self::isEnabled() && $configured,
            'provider'    => \ShopNiliya\Services\SettingRepository::get('ai_provider', 'openai-compatible'),
            'model'       => \ShopNiliya\Services\SettingRepository::get('ai_model', 'gpt-4o-mini'),
            'api_base_set'=> \ShopNiliya\Services\SettingRepository::get('ai_api_base', '') !== '',
            'key_set'     => $keySet,
        ];
    }

    /** ساخت پرامپت و اجرای اقدامات استاندارد فروشگاه */
    public static function run(string $action, array $input): string
    {
        $provider = self::provider();
        if (!$provider->isConfigured()) {
            throw new \RuntimeException('سرویس هوش مصنوعی هنوز پیکربندی نشده است.');
        }
        switch ($action) {
            case 'product-description':
                $name = htmlspecialchars($input['name'] ?? 'محصول', ENT_QUOTES);
                $features = htmlspecialchars(implode('، ', (array) ($input['features'] ?? [])), ENT_QUOTES);
                return $provider->generate(
                    "یک توضیح فروشگاهی حرفه‌ای ۱۲۰ تا ۱۸۰ کلمه‌ای فارسی برای محصول «{$name}» بنویس." .
                    ($features !== '' ? " ویژگی‌ها: {$features}." : '') .
                    " لحن گرم و صادقانه، بدون ادعای درمانی، مناسب فروشگاه آرایشی و بهداشتی. فقط توضیح را بنویس."
                );

            case 'seo-suggest':
                $name = htmlspecialchars($input['name'] ?? 'محصول', ENT_QUOTES);
                return $provider->generate(
                    "برای محصول «{$name}» یک عنوان SEO حداکثر ۶۰ نویسه و یک متا دیسکریپشن حداکثر ۱۵۵ نویسه به فارسی پیشنهاد بده. خروجی را به صورت JSON با کلیدهای meta_title و meta_description بده."
                );

            case 'category-suggest':
                $name = htmlspecialchars($input['name'] ?? 'محصول', ENT_QUOTES);
                return $provider->generate(
                    "برای محصول «{$name}» مناسب‌ترین دسته از میان این‌ها را پیشنهاد بده: آرایشی لب، آرایشی صورت، آرایشی چشم، مراقبت پوست، مراقبت مو، بهداشت و مراقبت بدن، عطر و اسپلش. فقط نام دسته را بده."
                );

            case 'product-title':
                $name = htmlspecialchars($input['name'] ?? 'محصول', ENT_QUOTES);
                return $provider->generate(
                    "برای محصول «{$name}» سه عنوان فروشگاهی جذاب و کوتاه فارسی پیشنهاد بده؛ هر عنوان در یک خط. از علائم اضافه استفاده نکن."
                );

            case 'banner-copy':
                $name = htmlspecialchars($input['name'] ?? 'محصول', ENT_QUOTES);
                return $provider->generate(
                    "برای بنر تبلیغاتی محصول «{$name}» یک تیتر کوتاه (حداکثر ۶ کلمه) و یک توضیح یک‌جمله‌ای فارسی برای فروشگاه آرایشی بنویس. خروجی JSON با کلیدهای title و text."
                );

            case 'attribute-suggest':
                $name = htmlspecialchars($input['name'] ?? 'محصول', ENT_QUOTES);
                return $provider->generate(
                    "برای محصول «{$name}» چهار ویژگی کلیدی (جفت عنوان: مقدار) به فارسی پیشنهاد بده؛ هر ویژگی در یک خط با فرمت «عنوان: مقدار»."
                );

            case 'product-title':
                $name = htmlspecialchars($input['name'] ?? 'محصول', ENT_QUOTES);
                return $provider->generate(
                    "برای محصول «{$name}» سه عنوان فروشگاهی جذاب و کوتاه فارسی پیشنهاد بده؛ هر عنوان در یک خط. از علائم اضافه استفاده نکن."
                );

            case 'banner-copy':
                $name = htmlspecialchars($input['name'] ?? 'محصول', ENT_QUOTES);
                return $provider->generate(
                    "برای بنر تبلیغاتی محصول «{$name}» یک تیتر کوتاه (حداکثر ۶ کلمه) و یک توضیح یک‌جمله‌ای فارسی برای فروشگاه آرایشی بنویس. خروجی JSON با کلیدهای title و text."
                );

            case 'attribute-suggest':
                $name = htmlspecialchars($input['name'] ?? 'محصول', ENT_QUOTES);
                return $provider->generate(
                    "برای محصول «{$name}» چهار ویژگی کلیدی (جفت عنوان: مقدار) به فارسی پیشنهاد بده؛ هر ویژگی در یک خط با فرمت «عنوان: مقدار»."
                );

            case 'product-title':
                $name = htmlspecialchars($input['name'] ?? 'محصول', ENT_QUOTES);
                return $provider->generate(
                    "برای محصول «{$name}» سه عنوان فروشگاهی جذاب و کوتاه فارسی پیشنهاد بده؛ هر عنوان در یک خط. از علائم اضافه استفاده نکن."
                );

            case 'banner-copy':
                $name = htmlspecialchars($input['name'] ?? 'محصول', ENT_QUOTES);
                return $provider->generate(
                    "برای بنر تبلیغاتی محصول «{$name}» یک تیتر کوتاه (حداکثر ۶ کلمه) و یک توضیح یک‌جمله‌ای فارسی برای فروشگاه آرایشی بنویس. خروجی JSON با کلیدهای title و text."
                );

            case 'attribute-suggest':
                $name = htmlspecialchars($input['name'] ?? 'محصول', ENT_QUOTES);
                return $provider->generate(
                    "برای محصول «{$name}» چهار ویژگی کلیدی (جفت عنوان: مقدار) به فارسی پیشنهاد بده؛ هر ویژگی در یک خط با فرمت «عنوان: مقدار»."
                );

            case 'blog-draft':
                $topic = htmlspecialchars($input['topic'] ?? 'مراقبت پوست', ENT_QUOTES);
                return $provider->generate(
                    "یک مقاله وبلاگ ۴۰۰ کلمه‌ای فارسی با ساختار (مقدمه، ۳ زیرعنوان H2، جمع‌بندی) درباره «{$topic}» برای مخاطب عمومی و لحن دوستانه بنویس. ادعای درمانی نکن."
                );

            case 'customer-reply':
                $q = htmlspecialchars($input['question'] ?? '', ENT_QUOTES);
                return $provider->generate(
                    "به این سؤال مشتری فروشگاه آرایشی به‌صورت دوستانه و کوتاه فارسی پاسخ بده: «{$q}». اگر درباره سلامت پوست/بدن است توصیه به مشورت متخصص کن."
                );

            default:
                throw new \RuntimeException('اقدام هوش مصنوعی نامعتبر است.');
        }
    }
}
