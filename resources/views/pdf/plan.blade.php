<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>{{ $plan->title }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #222; direction: rtl; }
        h1 { font-size: 20px; margin-bottom: 4px; }
        .meta { color: #555; margin-bottom: 16px; }
        .summary { margin-bottom: 20px; padding: 10px; background: #f5f5f5; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #ccc; padding: 6px 8px; text-align: right; }
        th { background: #eee; }
        .day-title { margin-top: 18px; font-size: 14px; font-weight: bold; }
    </style>
</head>
<body>
    <h1>{{ $plan->title }}</h1>
    <div class="meta">
        <div>{{ $plan->governorate }}@if($plan->city) — {{ $plan->city }}@endif</div>
        @if($plan->start_date || $plan->end_date)
            <div>
                @if($plan->start_date){{ $plan->start_date->format('Y-m-d') }}@endif
                @if($plan->end_date) → {{ $plan->end_date->format('Y-m-d') }}@endif
            </div>
        @endif
        @if($plan->trip_type)<div>نوع الرحلة: {{ $plan->trip_type }}</div>@endif
        @if($plan->budget_tier)<div>الميزانية: {{ $plan->budget_tier }}</div>@endif
    </div>

    @if($plan->summary)
        <div class="summary">{{ $plan->summary }}</div>
    @endif

    @php $grouped = $plan->items->groupBy('day_number'); @endphp

    @forelse($grouped as $day => $items)
        <div class="day-title">اليوم {{ $day }}</div>
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>المكان</th>
                    <th>الوقت</th>
                    <th>المدة (دقيقة)</th>
                    <th>ملاحظات</th>
                </tr>
            </thead>
            <tbody>
                @foreach($items as $item)
                    <tr>
                        <td>{{ $item->visit_order }}</td>
                        <td>{{ $item->place?->name_ar ?? ('#' . $item->place_id) }}</td>
                        <td>
                            @if($item->start_time || $item->end_time)
                                {{ $item->start_time ? substr((string) $item->start_time, 0, 5) : '—' }}
                                –
                                {{ $item->end_time ? substr((string) $item->end_time, 0, 5) : '—' }}
                            @elseif($item->estimated_arrival)
                                {{ substr((string) $item->estimated_arrival, 0, 5) }}
                            @else
                                —
                            @endif
                        </td>
                        <td>{{ $item->estimated_visit_minutes ?? '—' }}</td>
                        <td>{{ $item->notes ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @empty
        <p>لا توجد عناصر في هذه الخطة.</p>
    @endforelse
</body>
</html>
