@extends('layouts.admin')

@section('content')
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
        <div class="mb-8 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h1 class="text-3xl font-bold text-gray-900 mb-2">Lượt tải app</h1>
                <p class="text-gray-600 max-w-2xl">
                    Số lần khách cài BluLavelle từ App Store. Apple thường gửi số của một ngày sau khoảng 2 ngày.
                </p>
            </div>
            @if($configured)
                <form method="POST" action="{{ route('admin.app-store.sync') }}">
                    @csrf
                    <button type="submit" class="px-4 py-2 rounded-xl bg-sky-600 text-white font-semibold hover:bg-sky-700">
                        Cập nhật
                    </button>
                </form>
            @endif
        </div>

        @if (session('success'))
            <div class="mb-6 rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-green-800">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-red-800">{{ session('error') }}</div>
        @endif

        @unless($configured)
            <div class="mb-6 rounded-2xl border border-amber-200 bg-amber-50 px-5 py-4 text-amber-950">
                <p class="font-semibold mb-2">Chưa nối App Store.</p>
                <p class="text-sm leading-6">
                    Trong App Store Connect, vào Users and Access → Integrations → App Store Connect API, tạo key quyền Admin.
                    Điền Issuer ID, Key ID và đường dẫn file .p8 vào file môi trường của website.
                </p>
            </div>
        @endunless

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
            <section class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6 sm:col-span-1">
                <p class="text-sm font-medium text-gray-500">Lượt cài lần đầu</p>
                <p class="text-5xl font-bold text-gray-900 mt-2">{{ number_format($installs) }}</p>
                <p class="mt-3 text-sm text-gray-600">{{ $periodLabel }}</p>
            </section>
            <section class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                <p class="text-sm font-medium text-gray-500">Cài lại</p>
                <p class="text-5xl font-bold text-gray-900 mt-2">{{ number_format($redownloads) }}</p>
                <p class="mt-3 text-sm text-gray-600">Khách đã từng cài app rồi cài thêm lần nữa.</p>
            </section>
            <section class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                <p class="text-sm font-medium text-gray-500">Tổng trong 30 ngày</p>
                <p class="text-5xl font-bold text-gray-900 mt-2">{{ number_format($total) }}</p>
                <p class="mt-3 text-sm text-gray-600">
                    @if($updatedLabel)
                        Cập nhật lúc {{ $updatedLabel }}.
                    @else
                        Chưa kéo số từ Apple.
                    @endif
                </p>
            </section>
        </div>

        @if($summaryReport)
            <p class="mb-6 text-sm text-gray-500">
                Apple đang gửi bản tóm tắt. Bản này cho biết khách đến từ đâu, chưa cho biết họ bấm nút nào trên website.
            </p>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <section class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                <h2 class="text-lg font-bold text-gray-900">Khách đến từ đâu</h2>
                <p class="text-sm text-gray-500 mb-5">Mỗi dòng là một cách khách tìm thấy app.</p>
                <div class="space-y-4">
                    @forelse($bySource as $row)
                        <div>
                            <div class="flex items-baseline justify-between gap-4 text-sm">
                                <span class="font-medium text-gray-900">{{ $row['label'] }}</span>
                                <span class="font-semibold text-gray-900">{{ number_format($row['total']) }} <span class="font-normal text-gray-500">· {{ $row['share'] }}%</span></span>
                            </div>
                            <div class="mt-2 h-2 rounded-full bg-gray-100">
                                <div class="h-2 rounded-full bg-sky-500" style="width: {{ $row['share'] }}%"></div>
                            </div>
                        </div>
                    @empty
                        <p class="text-sm text-gray-500">Chưa có số. Bấm Cập nhật sau khi đã nối App Store.</p>
                    @endforelse
                </div>
            </section>

            <section class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                <h2 class="text-lg font-bold text-gray-900">Theo ngày</h2>
                <p class="text-sm text-gray-500 mb-5">Chỉ những ngày Apple đã gửi số.</p>
                <div class="space-y-3">
                    @forelse($byDate as $row)
                        <div class="grid grid-cols-[4.5rem_1fr_2rem] items-center gap-3 text-sm">
                            <span class="text-gray-600">{{ $row['label'] }}</span>
                            <div class="h-2 rounded-full bg-gray-100">
                                <div class="h-2 rounded-full bg-sky-500" style="width: {{ max($row['width'], 8) }}%"></div>
                            </div>
                            <span class="text-right font-semibold text-gray-900">{{ number_format($row['total']) }}</span>
                        </div>
                    @empty
                        <p class="text-sm text-gray-500">Chưa có ngày nào.</p>
                    @endforelse
                </div>
            </section>
        </div>

        <section class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6 mt-6">
            <h2 class="text-lg font-bold text-gray-900">Nút trên website</h2>
            <p class="text-sm text-gray-500 mb-4">Đầu trang, chân trang, email đặt hàng và các chỗ khác có link tải app.</p>
            @if($byCampaign->isEmpty())
                <p class="text-sm text-gray-600">Chưa có số theo từng nút. Apple sẽ có phần này khi gửi báo cáo chi tiết.</p>
            @else
                <div class="divide-y divide-gray-100">
                    @foreach($byCampaign as $row)
                        <div class="flex items-center justify-between py-3 text-sm">
                            <span class="font-medium text-gray-900">{{ $campaignLabels[$row->campaign] ?? $row->campaign }}</span>
                            <span class="font-semibold text-gray-900">{{ number_format((int) $row->total) }}</span>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
@endsection
