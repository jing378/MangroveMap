<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlantingRecommendation extends Model
{
    public const SUITABILITY_LEVELS = [
        'highly_suitable' => 'Highly suitable',
        'moderately_suitable' => 'Moderately suitable',
        'marginally_suitable' => 'Marginally suitable',
        'not_suitable' => 'Not suitable',
    ];

    /**
     * What one recommended genus can be rated, best first. A genus that is not suitable is simply not
     * recommended, so "not_suitable" is only ever the whole area's verdict.
     */
    public const GENUS_LEVELS = ['highly_suitable', 'moderately_suitable', 'marginally_suitable'];

    protected $fillable = [
        'user_id',
        'delineation_id',
        'name',
        'features',
        'suitability',
        'recommended_genera',
        'genus_suitability',
        'recommendation',
        'site_notes',
    ];

    protected $casts = [
        'features' => 'array',
        'recommended_genera' => 'array',
        'genus_suitability' => 'array',
    ];

    /**
     * The best rating among the given genus ratings (the area's overall suitability), or null for none.
     *
     * @param  array<string, string>  $ratings  genus => level
     */
    public static function bestGenusLevel(array $ratings): ?string
    {
        foreach (self::GENUS_LEVELS as $level) {
            if (in_array($level, $ratings, true)) {
                return $level;
            }
        }

        return null;
    }

    /**
     * Each recommended genus with its own suitability, best first (then in the order they were picked).
     * Recommendations saved before per-genus ratings give every genus the area's overall suitability.
     *
     * @return list<array{genus: string, suitability: string, suitability_label: string}>
     */
    public function genusRatings(): array
    {
        if ($this->suitability === 'not_suitable') {
            return [];
        }

        $stored = collect($this->genus_suitability ?? [])
            ->mapWithKeys(fn ($level, $genus) => [mb_strtolower((string) $genus) => $level]);
        $fallback = in_array($this->suitability, self::GENUS_LEVELS, true) ? $this->suitability : self::GENUS_LEVELS[0];
        $rank = fn (string $level) => array_search($level, self::GENUS_LEVELS, true);

        return collect($this->recommended_genera ?? [])
            ->values()
            ->map(function (string $genus, int $order) use ($stored, $fallback) {
                $level = $stored->get(mb_strtolower($genus));

                return [
                    'genus' => $genus,
                    'suitability' => in_array($level, self::GENUS_LEVELS, true) ? $level : $fallback,
                    'order' => $order,
                ];
            })
            ->sort(fn ($a, $b) => [$rank($a['suitability']), $a['order']] <=> [$rank($b['suitability']), $b['order']])
            ->map(fn ($rating) => [
                'genus' => $rating['genus'],
                'suitability' => $rating['suitability'],
                'suitability_label' => self::SUITABILITY_LEVELS[$rating['suitability']],
            ])
            ->values()
            ->all();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function delineation(): BelongsTo
    {
        return $this->belongsTo(Delineation::class);
    }

    /**
     * Experts see every recommendation; residents see freely drawn areas and those
     * on delineations that are still approved (same rule as the details panel).
     */
    public function scopeVisibleOnMapTo($query, User $user)
    {
        if ($user->isExpert()) {
            return $query;
        }

        return $query->where(fn ($q) => $q
            ->whereNull('delineation_id')
            ->orWhereHas('delineation', fn ($d) => $d->approved()));
    }

    /** @return array<string, mixed> */
    public function toMapPayload(): array
    {
        return array_merge($this->only([
            'id', 'user_id', 'delineation_id', 'name', 'features', 'suitability',
            'recommended_genera', 'recommendation', 'site_notes',
        ]), [
            'suitability_label' => self::SUITABILITY_LEVELS[$this->suitability] ?? $this->suitability,
            'genus_ratings' => $this->genusRatings(),
            'expert_name' => $this->user?->name,
            'delineation_name' => $this->delineation?->name,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ]);
    }

    /** Summary shown in the Map/Delineate details panel of the linked delineation. */
    public function toDelineationPanelPayload(): array
    {
        return [
            'id' => $this->id,
            'suitability' => $this->suitability,
            'suitability_label' => self::SUITABILITY_LEVELS[$this->suitability] ?? $this->suitability,
            'recommended_genera' => $this->recommended_genera ?? [],
            'genus_ratings' => $this->genusRatings(),
            'recommendation' => $this->recommendation,
            'expert_name' => $this->user?->name,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
