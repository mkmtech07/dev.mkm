<?php

namespace App\Services\Erp;

use App\Services\Billing\Gst;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

final readonly class ReportingWindow
{
    public function __construct(public string $from, public string $to, public ?int $year) {}

    public static function fromRequest(Request $request, int $fiscalStartMonth): self
    {
        $data = validator($request->query(), [
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d',
            'year' => 'nullable|integer|between:1900,9998',
        ])->validate();

        $today = today(Gst::TIMEZONE);
        $year = isset($data['year']) ? (int) $data['year'] : null;
        $start = $year ? Carbon::create($year, $fiscalStartMonth, 1, 0, 0, 0, Gst::TIMEZONE) : $today->copy()->startOfMonth();
        $end = $year ? $start->copy()->addYear()->subDay() : $today;
        $range = validator([
            'from' => $data['from'] ?? $start->toDateString(),
            'to' => $data['to'] ?? $end->toDateString(),
        ], [
            'from' => ['required', ...($year ? ['after_or_equal:'.$start->toDateString()] : [])],
            'to' => ['required', 'after_or_equal:from', ...($year ? ['before_or_equal:'.$end->toDateString()] : [])],
        ])->validate();

        return new self($range['from'], $range['to'], $year);
    }

    public function filterDates(Builder|EloquentBuilder $rows, string $column): void
    {
        $until = Carbon::parse($this->to, Gst::TIMEZONE)->addDay()->toDateString();
        $rows->where($column, '>=', $this->from)->where($column, '<', $until);
    }

    public function timestamps(): array
    {
        return [
            Carbon::parse($this->from, Gst::TIMEZONE)->startOfDay()->utc()->toDateTimeString(),
            Carbon::parse($this->to, Gst::TIMEZONE)->addDay()->startOfDay()->utc()->toDateTimeString(),
        ];
    }
}
