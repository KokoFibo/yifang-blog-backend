<?php

namespace App\Http\Controllers;

use App\Models\HeroSchedule;
use App\Rules\AllowedImageUrl;
use App\Support\Toast;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DeveloperHeroScheduleController extends Controller
{
    public function __construct()
    {
        $this->middleware('developer');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        HeroSchedule::create($data + ['created_by' => $request->user()->id]);

        return back()->with('toast', Toast::success(__('Hero schedule created.')));
    }

    public function update(Request $request, HeroSchedule $heroSchedule): RedirectResponse
    {
        $data = $this->validated($request, $heroSchedule);
        $heroSchedule->update($data);

        return back()->with('toast', Toast::success(__('Hero schedule updated.')));
    }

    public function destroy(HeroSchedule $heroSchedule): RedirectResponse
    {
        $heroSchedule->delete();

        return back()->with('toast', Toast::success(__('Hero schedule deleted.')));
    }

    private function validated(Request $request, ?HeroSchedule $except = null): array
    {
        $data = $request->validate([
            'image_url' => ['required', 'string', 'max:700', new AllowedImageUrl(__('Hero image'))],
            'subtitle_en' => ['nullable', 'string', 'max:500'],
            'subtitle_zh' => ['nullable', 'string', 'max:500'],
            'text_color' => ['required', 'regex:/^#[0-9a-f]{6}$/i'],
            'desktop_font_size' => ['required', 'integer', 'between:18,160'],
            'tablet_font_size' => ['required', 'integer', 'between:16,140'],
            'mobile_font_size' => ['required', 'integer', 'between:14,100'],
            'font_weight' => ['required', Rule::in(['regular', 'medium', 'bold', 'extrabold'])],
            'text_align' => ['required', Rule::in(['left', 'center', 'right'])],
            'vertical_position' => ['required', Rule::in(['top', 'center', 'bottom'])],
            'max_width' => ['required', 'integer', 'between:30,100'],
            'line_height' => ['required', 'integer', 'between:80,220'],
            'letter_spacing' => ['required', 'integer', 'between:-5,20'],
            'outline_color' => ['required', 'regex:/^#[0-9a-f]{6}$/i'],
            'outline_width' => ['required', 'integer', 'between:0,12'],
            'shadow_enabled' => ['boolean'],
            'shadow_intensity' => ['required', 'integer', 'between:0,100'],
            'animation_type' => ['required', Rule::in(['none', 'fade-in', 'fade-up', 'fade-down', 'slide-left', 'slide-right', 'zoom-in', 'blur-reveal', 'typewriter', 'word-reveal'])],
            'animation_duration' => ['required', 'integer', 'between:0,3000'],
            'animation_delay' => ['required', 'integer', 'between:0,3000'],
            'animation_easing' => ['required', Rule::in(['power1.out', 'power2.out', 'power3.out', 'back.out(1.4)', 'elastic.out(1,0.5)', 'none'])],
            'image_focus' => ['required', Rule::in(['top', 'center', 'bottom'])],
            'snow_enabled' => ['boolean'],
            'start_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'end_at' => ['required', 'date_format:Y-m-d\TH:i'],
        ]);

        if (trim((string) ($data['subtitle_en'] ?? '')) === '' && trim((string) ($data['subtitle_zh'] ?? '')) === '') {
            throw ValidationException::withMessages([
                'subtitle_en' => __('At least one subtitle language is required.'),
            ]);
        }

        $timezone = 'Asia/Jakarta';
        $start = Carbon::createFromFormat('Y-m-d\TH:i', $data['start_at'], $timezone)->utc();
        $end = Carbon::createFromFormat('Y-m-d\TH:i', $data['end_at'], $timezone)->utc();
        if ($end->lte($start)) {
            throw ValidationException::withMessages(['end_at' => __('End time must be after start time.')]);
        }

        $overlap = HeroSchedule::query()
            ->where('start_at', '<', $end)
            ->where('end_at', '>', $start)
            ->when($except, fn ($query) => $query->where('id', '<>', $except->id))
            ->exists();
        if ($overlap) {
            throw ValidationException::withMessages([
                'start_at' => __('This schedule overlaps another hero schedule.'),
            ]);
        }

        return [
            'image_url' => $data['image_url'],
            'subtitle_en' => trim((string) ($data['subtitle_en'] ?? '')) ?: null,
            'subtitle_zh' => trim((string) ($data['subtitle_zh'] ?? '')) ?: null,
            'text_color' => $data['text_color'],
            'desktop_font_size' => $data['desktop_font_size'],
            'tablet_font_size' => $data['tablet_font_size'],
            'mobile_font_size' => $data['mobile_font_size'],
            'font_weight' => $data['font_weight'],
            'text_align' => $data['text_align'],
            'vertical_position' => $data['vertical_position'],
            'max_width' => $data['max_width'],
            'line_height' => $data['line_height'],
            'letter_spacing' => $data['letter_spacing'],
            'outline_color' => $data['outline_color'],
            'outline_width' => $data['outline_width'],
            'shadow_enabled' => (bool) ($data['shadow_enabled'] ?? false),
            'shadow_intensity' => $data['shadow_intensity'],
            'animation_type' => $data['animation_type'],
            'animation_duration' => $data['animation_duration'],
            'animation_delay' => $data['animation_delay'],
            'animation_easing' => $data['animation_easing'],
            'image_focus' => $data['image_focus'],
            'snow_enabled' => (bool) ($data['snow_enabled'] ?? false),
            'start_at' => $start,
            'end_at' => $end,
        ];
    }
}
