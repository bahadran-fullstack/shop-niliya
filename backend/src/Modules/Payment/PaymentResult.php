<?php
declare(strict_types=1);

namespace ShopNiliya\Modules\Payment;

/** نتیجه پرداخت با وضعیت صریح */
final class PaymentResult
{
    public function __construct(
        public readonly bool $ok,
        public readonly ?string $refId = null,
        public readonly ?string $error = null,
    ) {}

    public static function success(string $refId): self { return new self(true, $refId, null); }
    public static function failure(string $error): self { return new self(false, null, $error); }
}
