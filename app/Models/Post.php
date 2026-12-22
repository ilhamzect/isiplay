<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Post extends Model
{
    protected $fillable = ['title', 'slug', 'category', 'image', 'excerpt', 'body', 'is_published', 'published_at'];

    protected function casts(): array
    {
        return ['is_published' => 'boolean', 'published_at' => 'datetime'];
    }

    /** Published and not scheduled for later. */
    public function scopePublished(Builder $q): void
    {
        $q->where('is_published', true)->where('published_at', '<=', now());
    }

    /** Markdown → HTML. Raw HTML in the source is escaped, links can't be javascript:. */
    public function html(): string
    {
        return Str::markdown((string) $this->body, ['html_input' => 'escape', 'allow_unsafe_links' => false]);
    }

    /** Short text for cards and the meta description. */
    public function summary(int $limit = 120): string
    {
        return Str::limit(trim($this->excerpt ?: strip_tags($this->html())), $limit);
    }
}
