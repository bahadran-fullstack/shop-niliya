<?php
declare(strict_types=1);

namespace ShopNiliya\Controllers;

use ShopNiliya\Core\Request;
use ShopNiliya\Core\Response;
use ShopNiliya\Modules\Torob\TorobFeed;

/** خروجی فید XML محصولات برای ترب (ثبت URL این مسیر در پنل فروشندگان ترب) */
final class TorobController
{
    public static function feed(Request $req, array $params): void
    {
        // فید عمومی است؛ محدودیت نرخ برای جلوگیری از سوءاستفاده
        Response::xml(TorobFeed::build());
    }
}
