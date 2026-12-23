<?php

namespace App\Models;

use App\Support\Messaging\AutomationCatalog;
use Database\Factories\AutomationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

#[Fillable(['key', 'is_enabled', 'delay', 'channels', 'subject', 'body', 'button_label', 'url', 'coupon_code'])]
class Automation extends Model
{
    /** @use HasFactory<AutomationFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_enabled' => 'boolean', 'channels' => 'array'];
    }

    /**
     * The automatic messages of the shop, created from their default wording the first time they are needed.
     *
     * @return Collection<string, Automation>
     */
    public static function ensureAll(): Collection
    {
        foreach (AutomationCatalog::definitions() as $key => $definition) {
            static::query()->firstOrCreate(['key' => $key], [
                'is_enabled' => false,
                'delay' => $definition['delay'],
                'channels' => $definition['channels'],
                'subject' => $definition['subject'],
                'body' => $definition['body'],
                'button_label' => $definition['button_label'],
                'url' => $definition['url'],
            ]);
        }

        return static::query()->get()->keyBy('key')->sortBy(fn (self $automation): int => array_search($automation->key, array_keys(AutomationCatalog::definitions()), true));
    }
}
