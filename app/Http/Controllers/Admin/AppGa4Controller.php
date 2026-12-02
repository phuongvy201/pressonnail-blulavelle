<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AppGa4Analytics;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AppGa4Controller extends Controller
{
    /** @var array<string, string> */
    private const LABELS = [
        'screen_view' => 'Xem màn hình',
        'view_item' => 'Xem sản phẩm',
        'search' => 'Tìm kiếm',
        'add_to_wishlist' => 'Lưu sản phẩm',
        'nail_try_on' => 'Thử móng xong',
        'add_to_cart' => 'Thêm vào giỏ',
        'begin_checkout' => 'Bắt đầu thanh toán',
        'add_shipping_info' => 'Chọn giao hàng',
        'add_payment_info' => 'Mở trang thẻ',
        'purchase' => 'Mua hàng',
    ];

    public function index(Request $request, AppGa4Analytics $analytics): View
    {
        $days = (int) $request->query('days', 7);
        if (! in_array($days, [7, 14, 30, 90], true)) {
            $days = 7;
        }

        $report = $analytics->isInitialized()
            ? $analytics->report($days)
            : [
                'active_users' => 0,
                'sessions' => 0,
                'event_count' => 0,
                'events' => [],
                'by_date' => [],
                'error' => 'Chưa có file credentials GA4. Vào Analytics Settings và tải file JSON của Google Cloud.',
            ];

        $maxDay = max(1, ...array_map(fn (array $row) => $row['count'], $report['by_date'] ?: [['count' => 1]]));

        return view('admin.app-ga4.index', [
            'configured' => $analytics->isInitialized(),
            'days' => $days,
            'propertyId' => (string) config('services.google.analytics.app_property_id'),
            'streamId' => (string) config('services.google.analytics.app_stream_id'),
            'report' => $report,
            'labels' => self::LABELS,
            'byDate' => array_map(fn (array $row) => [
                'label' => $row['date'],
                'count' => $row['count'],
                'width' => (int) round(($row['count'] / $maxDay) * 100),
            ], $report['by_date']),
        ]);
    }
}
