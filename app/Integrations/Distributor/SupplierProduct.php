<?php

namespace App\Integrations\Distributor;

/** One item from a distributor's price list, normalised. */
final class SupplierProduct
{
    public function __construct(
        public readonly string $sku,
        public readonly string $name,
        public readonly string $gameName,
        public readonly float $cost,
        public readonly bool $available = true,
        public readonly ?string $gameCode = null,
        /** @var array<string, mixed> stored on product_suppliers.meta, handed back in FulfilmentRequest */
        public readonly array $meta = [],
        /** @var list<array{key:string,label:string,type?:string,required?:bool,options?:list<string>}>|null checkout form as the distributor defines it; [] = nothing to fill in, null = not defined (a preset is used) */
        public readonly ?array $inputFields = null,
        public readonly ?int $slaMinutes = null,
        /** Does the distributor offer an account (nickname) check for this game? null = unknown */
        public readonly ?bool $nicknameCheck = null,
        /** Voucher brands are listed under the "Voucher" tab. */
        public readonly bool $voucher = false,
        /** Poster of the game at the distributor, copied once when the game is created. */
        public readonly ?string $gameImage = null,
    ) {}
}
