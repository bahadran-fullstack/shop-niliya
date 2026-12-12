<?php
declare(strict_types=1);

namespace ShopNiliya\Controllers;

use ShopNiliya\Core\Request;
use ShopNiliya\Core\Response;
use ShopNiliya\Services\SettingRepository;

/** سلامت سرویس + اطلاعات عمومی تماس برای فرانت‌اند */
final class HealthController
{
    public static function handle(Request $req, array $params): void
    {
        Response::ok([
            'service' => 'shop-niliya-api',
            'version' => 'v1',
            'time'    => date('c'),
            'contact' => [
                'phone'     => SettingRepository::get('contact_phone'),
                'whatsapp'  => SettingRepository::get('contact_whatsapp'),
                'instagram' => SettingRepository::get('contact_instagram'),
                'bale'      => SettingRepository::get('contact_bale'),
                'hours'     => SettingRepository::get('contact_hours'),
            ],
            'site' => [
                'title'   => SettingRepository::get('site_title'),
                'tagline' => SettingRepository::get('site_tagline'),
            ],
        ]);
    }
}
