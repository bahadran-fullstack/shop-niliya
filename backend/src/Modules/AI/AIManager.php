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

    public static function isReady(): bool
    {
        try {
            return self::provider()->isConfigured();
        } catch (\Throwable) {
            return false;
        }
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
