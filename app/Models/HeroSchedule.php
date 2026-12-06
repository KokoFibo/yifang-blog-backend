<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class HeroSchedule extends Model
{
    protected $fillable = [
        'image_url',
        'subtitle_en',
        'subtitle_zh',
        'text_color',
        'desktop_font_size',
        'tablet_font_size',
        'mobile_font_size',
        'font_weight',
        'text_align',
        'vertical_position',
        'max_width',
        'line_height',
        'letter_spacing',
        'outline_color',
        'outline_width',
        'shadow_enabled',
        'shadow_intensity',
        'animation_type',
        'animation_duration',
        'animation_delay',
        'animation_easing',
        'image_focus',
        'snow_enabled',
        'start_at',
        'end_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'snow_enabled' => 'boolean',
            'shadow_enabled' => 'boolean',
            'desktop_font_size' => 'integer',
            'tablet_font_size' => 'integer',
            'mobile_font_size' => 'integer',
            'max_width' => 'integer',
            'line_height' => 'integer',
            'letter_spacing' => 'integer',
            'outline_width' => 'integer',
            'shadow_intensity' => 'integer',
            'animation_duration' => 'integer',
            'animation_delay' => 'integer',
            'start_at' => 'datetime',
            'end_at' => 'datetime',
        ];
    }

    public function scopeActiveAt(Builder $query, ?CarbonInterface $time = null): Builder
    {
        $time ??= now();

        return $query->where('start_at', '<=', $time)->where('end_at', '>', $time);
    }

    public function statusAt(?CarbonInterface $time = null): string
    {
        $time ??= now();
        if ($this->start_at->lte($time) && $this->end_at->gt($time)) {
            return 'active';
        }

        return $this->start_at->gt($time) ? 'upcoming' : 'expired';
    }

    public function toDto(): array
    {
        $timezone = 'Asia/Jakarta';

        return [
            'id' => $this->id,
            'image_url' => $this->image_url,
            'subtitle_en' => $this->subtitle_en,
            'subtitle_zh' => $this->subtitle_zh,
            'text_color' => $this->text_color,
            'desktop_font_size' => $this->desktop_font_size,
            'tablet_font_size' => $this->tablet_font_size,
            'mobile_font_size' => $this->mobile_font_size,
            'font_weight' => $this->font_weight,
            'text_align' => $this->text_align,
            'vertical_position' => $this->vertical_position,
            'max_width' => $this->max_width,
            'line_height' => $this->line_height,
            'letter_spacing' => $this->letter_spacing,
            'outline_color' => $this->outline_color,
            'outline_width' => $this->outline_width,
            'shadow_enabled' => $this->shadow_enabled,
            'shadow_intensity' => $this->shadow_intensity,
            'animation_type' => $this->animation_type,
            'animation_duration' => $this->animation_duration,
            'animation_delay' => $this->animation_delay,
            'animation_easing' => $this->animation_easing,
            'image_focus' => $this->image_focus,
            'snow_enabled' => $this->snow_enabled,
            'start_at' => $this->start_at?->toIso8601String(),
            'end_at' => $this->end_at?->toIso8601String(),
            'start_local' => $this->start_at?->copy()->setTimezone($timezone)->format('Y-m-d\TH:i'),
            'end_local' => $this->end_at?->copy()->setTimezone($timezone)->format('Y-m-d\TH:i'),
            'status' => $this->statusAt(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
