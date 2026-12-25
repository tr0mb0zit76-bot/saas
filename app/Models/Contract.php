<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Contract extends Model
{
    use BelongsToTenant;

    public const PARTY_CUSTOMER = 'customer';

    public const PARTY_CARRIER = 'carrier';

    public const KIND_FRAMEWORK = 'framework';

    public const KIND_ONE_OFF = 'one_off';

    public const NUMBERING_OURS = 'ours';

    public const NUMBERING_COUNTERPARTY = 'counterparty';

    public const STATUS_DRAFT = 'draft';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_TERMINATED = 'terminated';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'contractor_id',
        'own_company_id',
        'party',
        'kind',
        'number',
        'contract_date',
        'numbering',
        'our_number',
        'our_date',
        'status',
        'valid_from',
        'valid_to',
        'is_default',
        'parent_id',
        'amendment_number',
        'amendment_date',
        'previous_number',
        'number_changed_at',
        'file_path',
        'original_name',
        'mime_type',
        'file_size',
        'storage_driver',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'contract_date' => 'date',
            'our_date' => 'date',
            'valid_from' => 'date',
            'valid_to' => 'date',
            'amendment_date' => 'date',
            'number_changed_at' => 'datetime',
            'is_default' => 'boolean',
        ];
    }

    public function contractor(): BelongsTo
    {
        return $this->belongsTo(Contractor::class);
    }

    public function ownCompany(): BelongsTo
    {
        return $this->belongsTo(Contractor::class, 'own_company_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function amendments(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function isAmendment(): bool
    {
        return $this->parent_id !== null;
    }
}
