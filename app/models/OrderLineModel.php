<?php

class OrderLineModel
{
    public function __construct(
        public ?int $id = null,
        public ?int $ordersId = null,
        public int $medicineId = 0,
        public ?int $packagingId = null,
        public string $medicineNameSnapshot = '',
        public string $packagingLabelSnapshot = 'Unité',
        public int $unitsPerPackSnapshot = 1,
        public int $quantityPacks = 1,
        public int $unitPriceAr = 0,
        public int $lineTotalAr = 0,
    ) {}

    public function computeLineTotalAr(): int
    {
        return $this->quantityPacks * $this->unitPriceAr;
    }

    public static function fromRow(array $row): self
    {
        return new self(
            id: isset($row['id']) ? (int) $row['id'] : null,
            ordersId: isset($row['orders_id']) ? (int) $row['orders_id'] : null,
            medicineId: (int) ($row['medicine_id'] ?? 0),
            packagingId: isset($row['packaging_id']) && $row['packaging_id'] !== null
                ? (int) $row['packaging_id']
                : null,
            medicineNameSnapshot: (string) ($row['medicine_name_snapshot'] ?? ''),
            packagingLabelSnapshot: (string) ($row['packaging_label_snapshot'] ?? 'Unité'),
            unitsPerPackSnapshot: (int) ($row['units_per_pack_snapshot'] ?? 1),
            quantityPacks: (int) ($row['quantity_packs'] ?? 1),
            unitPriceAr: (int) ($row['unit_price_ar'] ?? 0),
            lineTotalAr: (int) ($row['line_total_ar'] ?? 0),
        );
    }
}