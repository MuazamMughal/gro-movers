<?php

namespace App\Models;

use App\Enums\PageStatus;
use App\Enums\SystemPage;
use App\Models\Concerns\HasFaqs;
use App\Models\Concerns\HasSections;
use App\Models\Concerns\HasSeo;
use App\Models\Concerns\HasSlugRedirect;
use App\Support\Settings;
use Database\Factories\PageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['system_key', 'title', 'slug', 'status', 'template', 'admin_note', 'published_at'])]
class Page extends Model
{
    /** @use HasFactory<PageFactory> */
    use HasFactory, HasFaqs, HasSections, HasSeo, HasSlugRedirect, SoftDeletes;

    /** Slugs custom pages cannot use: they belong to other routes. */
    public const RESERVED_SLUGS = [
        'admin', 'services', 'service-areas', 'blog', 'reviews', 'forms', 'storage', 'static',
        'build', 'sitemap.xml', 'robots.txt', 'up', 'login', 'logout', 'page', 'preview',
    ];

    protected function casts(): array
    {
        return [
            'system_key' => SystemPage::class,
            'status' => PageStatus::class,
            'published_at' => 'datetime',
        ];
    }

    public static function system(SystemPage $key): ?self
    {
        return static::query()->where('system_key', $key)->first();
    }

    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('status', PageStatus::Published);
    }

    public function isPublished(): bool
    {
        return $this->status === PageStatus::Published;
    }

    public function isSystem(): bool
    {
        return $this->system_key !== null;
    }

    public function publicPath(): ?string
    {
        return $this->pathForSlug($this->slug);
    }

    protected function seoFallbackTitle(): string
    {
        // "Home | Company" says nothing to searchers; lead with what and where instead.
        if ($this->system_key === SystemPage::Home) {
            $city = Settings::get('general.address_city');
            $state = Settings::get('general.address_state');

            return $city ? 'Movers in '.implode(', ', array_filter([$city, $state])) : $this->title;
        }

        return $this->title;
    }

    public function pathForSlug(string $slug): ?string
    {
        if ($this->system_key !== null) {
            if (! $this->system_key->hasPublicUrl()) {
                return null;
            }

            return $this->system_key->fixedPath() ?? '/'.$slug;
        }

        return '/'.$slug;
    }
}
