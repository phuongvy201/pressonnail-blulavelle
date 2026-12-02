@extends('layouts.admin')

@section('title', 'App GA4')

@section('content')
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
        <div class="mb-8 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h1 class="text-3xl font-bold text-gray-900 mb-2">Số liệu app</h1>
                <p class="text-gray-600 max-w-2xl">
                    Sự kiện BluLavelle trên GA4 property {{ $propertyId }}, stream iOS {{ $streamId }}.
                    Số này không gồm lượt xem website. Báo cáo chuẩn có thể chậm vài giờ.
                </p>
            </div>
            <form method="GET" action="{{ route('admin.app-ga4.index') }}">
                <label for="app_ga4_days" class="sr-only">Khoảng thời gian</label>
                <select id="app_ga4_days" name="days" onchange="this.form.submit()"
                    class="px-4 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                    @foreach ([7 => '7 ngày', 14 => '14 ngày', 30 => '30 ngày', 90 => '90 ngày'] as $value => $label)
                        <option value="{{ $value }}" @selected($days === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </form>
        </div>

        @if ($report['error'])
            <div class="mb-6 rounded-2xl border border-amber-200 bg-amber-50 px-5 py-4 text-amber-950">
                <p class="font-semibold mb-1">Chưa lấy được số liệu</p>
                <p class="text-sm leading-6">{{ $report['error'] }}</p>
            </div>
        @endif

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
            <section class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                <p class="text-sm text-gray-500">Người dùng</p>
                <p class="mt-2 text-3xl font-bold text-gray-900">{{ number_format($report['active_users']) }}</p>
            </section>
            <section class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                <p class="text-sm text-gray-500">Phiên</p>
                <p class="mt-2 text-3xl font-bold text-gray-900">{{ number_format($report['sessions']) }}</p>
            </section>
            <section class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                <p class="text-sm text-gray-500">Tổng sự kiện</p>
                <p class="mt-2 text-3xl font-bold text-gray-900">{{ number_format($report['event_count']) }}</p>
            </section>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <section class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                <h2 class="text-lg font-semibold text-gray-900 mb-4">Sự kiện app</h2>
                <div class="divide-y divide-gray-100">
                    @forelse ($report['events'] as $event)
                        <div class="flex items-center justify-between py-3">
                            <div>
                                <p class="font-medium text-gray-900">{{ $labels[$event['name']] ?? $event['name'] }}</p>
                                <p class="text-xs text-gray-500">{{ $event['name'] }}</p>
                            </div>
                            <p class="text-lg font-semibold text-gray-900">{{ number_format($event['count']) }}</p>
                        </div>
                    @empty
                        <p class="text-sm text-gray-500">Chưa có sự kiện trong khoảng này.</p>
                    @endforelse
                </div>
            </section>

            <section class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                <h2 class="text-lg font-semibold text-gray-900 mb-4">Sự kiện theo ngày</h2>
                <div class="space-y-3">
                    @forelse ($byDate as $day)
                        <div>
                            <div class="flex justify-between text-sm text-gray-600 mb-1">
                                <span>{{ $day['label'] }}</span>
                                <span>{{ number_format($day['count']) }}</span>
                            </div>
                            <div class="h-2 rounded-full bg-gray-100">
                                <div class="h-2 rounded-full bg-sky-600" style="width: {{ $day['width'] }}%"></div>
                            </div>
                        </div>
                    @empty
                        <p class="text-sm text-gray-500">Chưa có ngày nào có sự kiện.</p>
                    @endforelse
                </div>
            </section>
        </div>
    </div>
@endsection
