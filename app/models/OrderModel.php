<?php

require_once __DIR__ . '/OrderLineModel.php';

class OrderModel
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_VALIDATED = 'validated';
    public const STATUS_DELIVERED = 'delivered';
    public const STATUS_CANCELLED = 'cancelled';

    public const ALLOWED_STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_VALIDATED,
        self::STATUS_DELIVERED,
        self::STATUS_CANCELLED,
    ];

    /** @param OrderLineModel[] $lines */
    public function __construct(
        public ?int $id = null,
        public int $createdBy = 0,
        public ?int $customerId = null,
        public string $status = self::STATUS_DRAFT,
        public int $totalAr = 0,
        public ?string $createdAt = null,
        public array $lines = [],
    ) {}

    public function computeTotalAr(): int
    {
        $total = 0;
        foreach ($this->lines as $line) {
            $total += $line->computeLineTotalAr();
        }
        return $total;
    }

    public static function fromRow(array $row, array $lines = []): self
    {
        return new self(
            id: isset($row['id']) ? (int) $row['id'] : null,
            createdBy: (int) ($row['created_by'] ?? 0),
            customerId: isset($row['customer_id']) && $row['customer_id'] !== null
                ? (int) $row['customer_id']
                : null,
            status: (string) ($row['status'] ?? self::STATUS_DRAFT),
            totalAr: (int) ($row['total_ar'] ?? 0),
            createdAt: isset($row['created_at']) ? (string) $row['created_at'] : null,
            lines: $lines,
        );
    }
}