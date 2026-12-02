<?php

namespace App\Models;

use App\Support\Branding;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Empresa (tenant). Agrupa y aísla todos los datos vía company_id.
 */
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
        ];
    }

    /**
     * Bytes del logo (el propio o un placeholder neutro).
     */
    public function logoBytes(): string
    {
        return $this->logo ? base64_decode($this->logo) : Branding::placeholderSvg();
    }

    /**
     * Tipo de contenido para servir el logo: el subido (PNG) o el placeholder (SVG).
     */
    public function logoContentType(): string
    {
        return $this->logo ? 'image/png' : 'image/svg+xml';
    }

    public function logoUrl(): string
    {
        return route('company.logo', ['company' => $this->id, 'v' => $this->updated_at?->timestamp]);
    }

    public function brandColor(): string
    {
        return $this->brand_color ?: '#4f46e5';
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function clients(): HasMany
    {
        return $this->hasMany(Client::class);
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }
}
