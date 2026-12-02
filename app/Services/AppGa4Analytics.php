<?php

namespace App\Services;

use App\Support\Settings;
use Exception;
use Google\Analytics\Data\V1beta\Client\BetaAnalyticsDataClient;
use Google\Analytics\Data\V1beta\DateRange;
use Google\Analytics\Data\V1beta\Dimension;
use Google\Analytics\Data\V1beta\Filter;
use Google\Analytics\Data\V1beta\Filter\InListFilter;
use Google\Analytics\Data\V1beta\Filter\StringFilter;
use Google\Analytics\Data\V1beta\Filter\StringFilter\MatchType;
use Google\Analytics\Data\V1beta\FilterExpression;
use Google\Analytics\Data\V1beta\FilterExpressionList;
use Google\Analytics\Data\V1beta\Metric;
use Google\Analytics\Data\V1beta\RunReportRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class AppGa4Analytics
{
    /** @var list<string> */
    public const EVENT_NAMES = [
        'screen_view',
        'view_item',
        'search',
        'add_to_wishlist',
        'nail_try_on',
        'add_to_cart',
        'begin_checkout',
        'add_shipping_info',
        'add_payment_info',
        'purchase',
    ];

    private ?BetaAnalyticsDataClient $client = null;

    private string $propertyId;

    private string $streamId;

    private string $serviceEmail = '';

    public function __construct()
    {
        $this->propertyId = (string) config('services.google.analytics.app_property_id', '563710339');
        $this->streamId = (string) config('services.google.analytics.app_stream_id', '16326024651');

        $configuredCredentialsPath = Settings::get(
            'analytics.google_analytics_credentials_path',
            config('services.google.analytics.credentials_path')
        );
        $credentialsPath = $configuredCredentialsPath ? (string) $configuredCredentialsPath : null;

        if ($credentialsPath && ! file_exists($credentialsPath) && Storage::exists($credentialsPath)) {
            $credentialsPath = Storage::path($credentialsPath);
        }

        if (! $this->propertyId || ! $credentialsPath || ! file_exists($credentialsPath)) {
            return;
        }

        $credentials = json_decode((string) file_get_contents($credentialsPath), true);
        $this->serviceEmail = is_array($credentials) ? (string) ($credentials['client_email'] ?? '') : '';

        try {
            $this->client = new BetaAnalyticsDataClient([
                'credentials' => $credentialsPath,
            ]);
        } catch (Exception $e) {
            Log::error('App GA4 client failed: '.$e->getMessage());
        }
    }

    public function isInitialized(): bool
    {
        return $this->client !== null && $this->propertyId !== '';
    }

    /**
     * @return array{
     *     active_users: int,
     *     sessions: int,
     *     event_count: int,
     *     events: list<array{name: string, count: int}>,
     *     by_date: list<array{date: string, count: int}>,
     *     error: string|null
     * }
     */
    public function report(int $days): array
    {
        $days = max(1, min(90, $days));
        $empty = [
            'active_users' => 0,
            'sessions' => 0,
            'event_count' => 0,
            'events' => array_map(fn (string $name) => ['name' => $name, 'count' => 0], self::EVENT_NAMES),
            'by_date' => [],
            'error' => null,
        ];

        if (! $this->client) {
            $empty['error'] = 'Chưa có file credentials GA4 của website, hoặc property app chưa được cấu hình.';

            return $empty;
        }

        $cacheKey = "app-ga4.{$this->propertyId}.{$this->streamId}.{$days}";

        try {
            return Cache::remember($cacheKey, 600, function () use ($days, $empty) {
                $summary = $this->summary($days);
                $counts = $this->eventCounts($days);

                return [
                    'active_users' => $summary['active_users'],
                    'sessions' => $summary['sessions'],
                    'event_count' => $summary['event_count'],
                    'events' => array_map(
                        fn (string $name) => ['name' => $name, 'count' => $counts[$name] ?? 0],
                        self::EVENT_NAMES
                    ),
                    'by_date' => $this->eventsByDate($days),
                    'error' => null,
                ];
            });
        } catch (Exception $e) {
            Log::error('App GA4 report failed: '.$e->getMessage());
            $who = $this->serviceEmail !== '' ? $this->serviceEmail : 'tài khoản service của website';
            $empty['error'] = 'GA4 từ chối property '.$this->propertyId.'. Trong GA4 mở Admin → Property access management và thêm '.$who.' với quyền Viewer.';

            return $empty;
        }
    }

    /**
     * @return array{active_users: int, sessions: int, event_count: int}
     */
    private function summary(int $days): array
    {
        $response = $this->client->runReport(new RunReportRequest([
            'property' => "properties/{$this->propertyId}",
            'date_ranges' => [$this->dateRange($days)],
            'metrics' => [
                new Metric(['name' => 'activeUsers']),
                new Metric(['name' => 'sessions']),
                new Metric(['name' => 'eventCount']),
            ],
            'dimension_filter' => $this->streamFilter(),
        ]));

        $row = $response->getRows()[0] ?? null;
        if (! $row) {
            return ['active_users' => 0, 'sessions' => 0, 'event_count' => 0];
        }

        $values = $row->getMetricValues();

        return [
            'active_users' => (int) $values[0]->getValue(),
            'sessions' => (int) $values[1]->getValue(),
            'event_count' => (int) $values[2]->getValue(),
        ];
    }

    /**
     * @return array<string, int>
     */
    private function eventCounts(int $days): array
    {
        $response = $this->client->runReport(new RunReportRequest([
            'property' => "properties/{$this->propertyId}",
            'date_ranges' => [$this->dateRange($days)],
            'dimensions' => [new Dimension(['name' => 'eventName'])],
            'metrics' => [new Metric(['name' => 'eventCount'])],
            'dimension_filter' => $this->streamAndEventsFilter(),
            'limit' => count(self::EVENT_NAMES),
        ]));

        $counts = [];
        foreach ($response->getRows() as $row) {
            $counts[$row->getDimensionValues()[0]->getValue()] = (int) $row->getMetricValues()[0]->getValue();
        }

        return $counts;
    }

    /**
     * @return list<array{date: string, count: int}>
     */
    private function eventsByDate(int $days): array
    {
        $response = $this->client->runReport(new RunReportRequest([
            'property' => "properties/{$this->propertyId}",
            'date_ranges' => [$this->dateRange($days)],
            'dimensions' => [new Dimension(['name' => 'date'])],
            'metrics' => [new Metric(['name' => 'eventCount'])],
            'dimension_filter' => $this->streamFilter(),
            'limit' => 100,
        ]));

        $rows = [];
        foreach ($response->getRows() as $row) {
            $raw = $row->getDimensionValues()[0]->getValue();
            $rows[] = [
                'sort' => $raw,
                'date' => strlen($raw) === 8
                    ? substr($raw, 6, 2).'/'.substr($raw, 4, 2)
                    : $raw,
                'count' => (int) $row->getMetricValues()[0]->getValue(),
            ];
        }

        usort($rows, fn (array $a, array $b) => strcmp($a['sort'], $b['sort']));

        return array_map(fn (array $row) => ['date' => $row['date'], 'count' => $row['count']], $rows);
    }

    private function dateRange(int $days): DateRange
    {
        return new DateRange([
            'start_date' => "{$days}daysAgo",
            'end_date' => 'today',
        ]);
    }

    private function streamFilter(): ?FilterExpression
    {
        if ($this->streamId === '') {
            return null;
        }

        return new FilterExpression([
            'filter' => new Filter([
                'field_name' => 'streamId',
                'string_filter' => new StringFilter([
                    'match_type' => MatchType::EXACT,
                    'value' => $this->streamId,
                ]),
            ]),
        ]);
    }

    private function streamAndEventsFilter(): FilterExpression
    {
        $eventFilter = new FilterExpression([
            'filter' => new Filter([
                'field_name' => 'eventName',
                'in_list_filter' => new InListFilter([
                    'values' => self::EVENT_NAMES,
                    'case_sensitive' => true,
                ]),
            ]),
        ]);

        $stream = $this->streamFilter();
        if (! $stream) {
            return $eventFilter;
        }

        return new FilterExpression([
            'and_group' => new FilterExpressionList([
                'expressions' => [$stream, $eventFilter],
            ]),
        ]);
    }
}
