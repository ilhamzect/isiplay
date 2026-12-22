<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Page extends Model
{
    protected $fillable = ['title', 'slug', 'body', 'meta_description', 'is_published', 'show_in_footer', 'sort'];

    protected function casts(): array
    {
        return ['is_published' => 'boolean', 'show_in_footer' => 'boolean'];
    }

    public function scopePublished(Builder $q): void
    {
        $q->where('is_published', true);
    }

    /** Markdown → HTML. Raw HTML in the source is escaped, links can't be javascript:. */
    public function html(): string
    {
        return Str::markdown((string) $this->body, ['html_input' => 'escape', 'allow_unsafe_links' => false]);
    }
}
