<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppleAnalyticsImport;
use App\Models\AppleAppDownload;
use App\Services\Apple\AppStoreAnalyticsSync;
use App\Support\Apple\AppStoreConnectToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Throwable;

class AppStoreAnalyticsController extends Controller
{
    public function index(): View
    {
        $since = now()->subDays(30)->toDateString();
        $base = AppleAppDownload::query()->where('stat_date', '>=', $since);

        $byType = (clone $base)
            ->selectRaw('download_type, SUM(counts) as total')
            ->groupBy('download_type')
            ->orderByDesc('total')
            ->get();
        $byCampaign = (clone $base)
            ->where('campaign', '!=', '')
            ->selectRaw('campaign, SUM(counts) as total')
            ->groupBy('campaign')
            ->orderByDesc('total')
            ->get();
        $bySource = (clone $base)
            ->selectRaw('source_type, SUM(counts) as total')
            ->groupBy('source_type')
            ->orderByDesc('total')
            ->limit(12)
            ->get();
        $byDate = (clone $base)
            ->selectRaw('stat_date, SUM(counts) as total')
            ->groupBy('stat_date')
            ->orderBy('stat_date')
            ->get();
        $lastImport = AppleAnalyticsImport::query()->latest('imported_at')->first();
        $total = (int) $byType->sum('total');
        $maxDay = max(1, (int) $byDate->max('total'));
        $reportName = (string) ($lastImport->report_name ?? '');

        return view('admin.app-store.index', [
            'configured' => AppStoreConnectToken::configured(),
            'since' => $since,
            'total' => $total,
            'installs' => (int) $byType->where('download_type', 'First-time download')->sum('total'),
            'redownloads' => (int) $byType->filter(fn ($row): bool => str_contains(strtolower((string) $row->download_type), 'redownload'))->sum('total'),
            'byCampaign' => $byCampaign,
            'bySource' => $bySource->map(fn ($row) => [
                'label' => self::sourceLabel((string) $row->source_type),
                'total' => (int) $row->total,
                'share' => $total > 0 ? (int) round(((int) $row->total / $total) * 100) : 0,
            ]),
            'byDate' => $byDate->map(fn ($row) => [
                'label' => $row->stat_date?->format('d/m'),
                'total' => (int) $row->total,
                'width' => (int) round(((int) $row->total / $maxDay) * 100),
            ]),
            'periodLabel' => self::periodLabel($byDate),
            'updatedLabel' => $lastImport?->imported_at?->timezone(config('app.timezone'))->format('d/m/Y H:i'),
            'summaryReport' => $reportName !== '' && ! str_contains($reportName, 'Detailed'),
            'campaignLabels' => self::campaignLabels(),
        ]);
    }

    public function sync(AppStoreAnalyticsSync $sync): RedirectResponse
    {
        if (! AppStoreConnectToken::configured()) {
            return back()->with('error', 'Chưa có APPLE_CONNECT_ISSUER_ID, APPLE_CONNECT_KEY_ID và file khóa .p8.');
        }

        set_time_limit(120);

        try {
            $result = $sync->sync(7);
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }

        $kind = str_contains($result['report'], 'Detailed') ? 'báo cáo chi tiết' : 'báo cáo tóm tắt';
        if ($result['rows'] === 0) {
            return back()->with('success', 'Đã hỏi Apple. Chưa có file mới, số trên trang là lần nhập gần nhất.');
        }

        return back()->with('success', 'Đã cập nhật '.$kind.'. '.$result['rows'].' dòng số liệu.');
    }

    /**
     * @param  \Illuminate\Support\Collection<int, mixed>  $byDate
     */
    private static function periodLabel($byDate): string
    {
        $first = $byDate->first()?->stat_date;
        $last = $byDate->last()?->stat_date;
        if ($first === null || $last === null) {
            return 'Chưa có ngày nào trong 30 ngày qua.';
        }
        $format = fn ($date): string => $date->format('d/m/Y');
        if ($first->toDateString() === $last->toDateString()) {
            return 'Có số ngày '.$format($first).'.';
        }

        return 'Có số từ '.$format($first).' đến '.$format($last).'.';
    }

    private static function sourceLabel(string $source): string
    {
        return match (strtolower(trim($source))) {
            'app store search' => 'Tìm trên App Store',
            'app store browse' => 'Xem trên App Store',
            'app referrer' => 'Từ app khác',
            'web referrer' => 'Từ trang web',
            'unavailable', '' => 'Apple không ghi nguồn',
            default => $source,
        };
    }

    /**
     * @return array<string, string>
     */
    private static function campaignLabels(): array
    {
        return [
            'website_header' => 'Đầu trang',
            'website_footer' => 'Chân trang',
            'website_hero' => 'Ảnh lớn trang chủ',
            'website_hero_qr' => 'Mã QR trang chủ',
            'website_tryon' => 'Thử nail',
            'website_mobile_menu' => 'Menu điện thoại',
            'order_confirmation' => 'Trang đặt hàng xong',
            'order_confirmation_email' => 'Email đặt hàng',
        ];
    }
}
