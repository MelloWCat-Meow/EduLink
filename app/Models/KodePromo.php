<?php

namespace App\Models;

use App\Models\Concerns\HasPrefixedKey;
use Database\Factories\KodePromoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A promo code for a parent's first paid order (CR-001). The discount is
 * fixed on the order as pesanan.potongan, so editing or switching off a code
 * never changes orders already made. Checked by App\Services\PromoPesanan.
 *
 * @property string $id_promo
 * @property string $kode
 * @property string $persentase
 * @property int|null $kuota
 * @property Carbon $berlaku_dari
 * @property Carbon $berlaku_sampai
 * @property bool $aktif
 */
#[Fillable(['kode', 'persentase', 'kuota', 'berlaku_dari', 'berlaku_sampai', 'aktif'])]
class KodePromo extends Model
{
    /** @use HasFactory<KodePromoFactory> */
    use HasFactory, HasPrefixedKey;

    protected $table = 'kode_promo';

    protected $primaryKey = 'id_promo';

    public $incrementing = false;

    protected $keyType = 'string';

    public function keyPrefix(): string
    {
        return 'PR';
    }

    /**
     * Upper case without spaces, as parents may type it either way.
     */
    public static function rapikan(?string $kode): string
    {
        return mb_strtoupper((string) preg_replace('/\s+/', '', (string) $kode));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'persentase' => 'decimal:2',
            'kuota' => 'integer',
            'berlaku_dari' => 'date',
            'berlaku_sampai' => 'date',
            'aktif' => 'boolean',
        ];
    }

    /**
     * @return Attribute<string, string>
     */
    protected function kode(): Attribute
    {
        return Attribute::set(fn (?string $nilai): string => self::rapikan($nilai));
    }

    /**
     * "10" rather than "10.00", for labels.
     */
    public function persenLabel(): string
    {
        return rtrim(rtrim((string) $this->persentase, '0'), '.').'%';
    }

    /**
     * Orders that currently use up the quota (see Pesanan::memakaiPromo).
     */
    public function jumlahTerpakai(): int
    {
        return $this->pesanan()->memakaiPromo()->count();
    }

    /**
     * Whether any order ever carried the code, even one cancelled since.
     * Such a code is kept (switched off instead of deleted).
     */
    public function pernahDipakai(): bool
    {
        return $this->pesanan()->exists();
    }

    /**
     * @return HasMany<Pesanan, $this>
     */
    public function pesanan(): HasMany
    {
        return $this->hasMany(Pesanan::class, 'id_promo', 'id_promo');
    }
}
