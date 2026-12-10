<?php

namespace Remp\CampaignModule\Tests\Unit;

use Illuminate\Contracts\Validation\Factory;
use Illuminate\Support\Arr;
use PHPUnit\Framework\Attributes\DataProvider;
use Remp\CampaignModule\Campaign;
use Remp\CampaignModule\Http\Requests\CampaignRequest;
use Remp\CampaignModule\Tests\TestCase;

class CampaignRequestTest extends TestCase
{
    #[DataProvider('provideFilters')]
    public function testFilterPatternsRules(array $filters, array $expectedErrors): void
    {
        $pageviewRulesWithoutDefault = [
            'display_banner_every' => 1,
            'display_n_times' => 1,
            'after_closed_hours' => 1,
            'after_clicked_hours' => 1,
        ];
        $request = CampaignRequest::create('/campaigns/validate', 'POST', [
            ...$filters,
            'pageview_rules' => $pageviewRulesWithoutDefault,
        ]);
        $rules = Arr::only($request->rules(), ['url_patterns', 'source_patterns']);
        $validator = $this->app->make(Factory::class)->make($request->validationData(), $rules);

        $this->assertSame($expectedErrors, $validator->errors()->toArray());
    }

    public static function provideFilters(): array
    {
        return [
            'UrlFilterOnlyAtWithBlankRow_Required' => [
                'filters' => [
                    'url_filter' => Campaign::URL_FILTER_ONLY_AT,
                    'url_patterns' => [''],
                    'source_filter' => Campaign::SOURCE_FILTER_ALL,
                    'source_patterns' => null,
                ],
                'expectedErrors' => [
                    'url_patterns' => ['Add at least one URL or switch the URL filter to "Everywhere".'],
                ],
            ],
            'SourceFilterSessionOnlyAtWithBlankRow_Required' => [
                'filters' => [
                    'url_filter' => Campaign::URL_FILTER_EVERYWHERE,
                    'url_patterns' => null,
                    'source_filter' => Campaign::SOURCE_FILTER_SESSION_ONLY_AT,
                    'source_patterns' => [''],
                ],
                'expectedErrors' => [
                    'source_patterns' => [
                        'Add at least one traffic source or switch the Traffic source filter to "Everywhere".',
                    ],
                ],
            ],
            'BothFiltersWithPattern_Valid' => [
                'filters' => [
                    'url_filter' => Campaign::URL_FILTER_ONLY_AT,
                    'url_patterns' => ['example.com/article'],
                    'source_filter' => Campaign::SOURCE_FILTER_SESSION_ONLY_AT,
                    'source_patterns' => ['news.example.com'],
                ],
                'expectedErrors' => [],
            ],
        ];
    }
}
