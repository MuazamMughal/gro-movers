<?php

namespace Tests\Feature\Site;

use App\Enums\SystemPage;
use App\Models\Area;
use App\Models\AreaServicePage;
use App\Models\Category;
use App\Models\Page;
use App\Models\Post;
use App\Models\Review;
use App\Models\Service;
use App\Support\Settings;
use Database\Seeders\BlogCategorySeeder;
use Database\Seeders\MenuSeeder;
use Database\Seeders\SettingsSeeder;
use Database\Seeders\SystemPagesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class LayoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([SettingsSeeder::class, SystemPagesSeeder::class, MenuSeeder::class, BlogCategorySeeder::class]);
    }

    /** The BreadcrumbList node of the page's JSON-LD graph. */
    private function breadcrumbSchema(string $html): ?array
    {
        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
        $graph = json_decode($m[1] ?? 'null', true)['@graph'] ?? [];

        return collect($graph)->firstWhere('@type', 'BreadcrumbList');
    }

    public function test_every_page_has_contact_bar_sticky_header_and_mobile_call_quote_bar()
    {
        $html = $this->get('/services')->assertOk()->getContent();

        $this->assertStringContainsString('data-call-location="top_bar"', $html);
        $this->assertStringContainsString('Serving Dallas–Fort Worth and moves nationwide', $html);
        $this->assertStringContainsString('<header class="sticky top-0', $html);
        $this->assertStringContainsString('aria-label="Call or get a quote"', $html);
        $this->assertStringContainsString('data-call-location="mobile_bar"', $html);
        $this->assertStringContainsString('href="tel:+12145550100"', $html);
        // The body reserves room for the fixed bar on phones (no content hidden, no layout shift).
        $this->assertMatchesRegularExpression('/<body class="[^"]*pb-16 md:pb-0/', $html);
        $this->assertStringContainsString('Skip to content', $html);
        // Tablet header: full number. With the full menu: a compact "Call Now" (the number is in the top bar).
        $this->assertStringContainsString('md:inline-flex! xl:hidden!" data-call-location="header"', $html);
        $this->assertStringContainsString('aria-label="Call (214) 555-0100" data-call-location="header"', $html);
    }

    public function test_social_icons_show_only_for_networks_with_a_url()
    {
        $this->assertStringNotContainsString('aria-label="Social media"', $this->get('/services')->getContent());

        Settings::set('general.social', ['facebook' => 'https://facebook.com/grosolve', 'pinterest' => 'https://pinterest.com/grosolve', 'instagram' => null]);

        $html = $this->get('/services')->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'aria-label="Social media"'), 'footer and top bar');
        $this->assertStringContainsString('href="https://facebook.com/grosolve"', $html);
        $this->assertStringContainsString('href="https://pinterest.com/grosolve"', $html);
        $this->assertStringContainsString(' on Pinterest"', $html);
        $this->assertStringNotContainsString(' on Instagram"', $html);
        $this->assertStringNotContainsString(' on LinkedIn"', $html);
    }

    public function test_home_has_no_breadcrumbs_and_inner_pages_do()
    {
        $home = Page::system(SystemPage::Home);
        $home->sections()->create(['type' => 'rich_text', 'data' => ['content' => '<p>Hi</p>'], 'is_visible' => true, 'sort' => 0]);

        $this->get('/')->assertOk()->assertDontSee('aria-label="Breadcrumb"', false);

        $about = Page::system(SystemPage::About);
        $html = $this->get($about->publicPath())->getContent();

        $this->assertStringContainsString('aria-label="Breadcrumb"', $html);
        $schema = $this->breadcrumbSchema($html);
        $this->assertSame(['Home', $about->title], array_column($schema['itemListElement'], 'name'));
        $this->assertSame(url('/').'/', $schema['itemListElement'][0]['item']);
        $this->assertSame(url($about->publicPath()), $schema['itemListElement'][1]['item']);
    }

    public function test_breadcrumb_trails_for_services_areas_and_blog()
    {
        $service = Service::factory()->create(['title' => 'Local Moving', 'slug' => 'local-moving']);
        $area = Area::factory()->create(['city' => 'Plano', 'state_code' => 'TX', 'slug' => 'plano-tx']);
        $area->services()->attach($service);
        AreaServicePage::factory()->for($area)->for($service)->create();
        $category = Category::where('slug', 'packing-guides')->sole();
        $post = Post::factory()->for($category)->create(['title' => 'Pack a Kitchen', 'slug' => 'pack-a-kitchen']);

        $trails = [
            '/services/local-moving' => ['Home', 'Moving Services', 'Local Moving'],
            '/service-areas/plano-tx' => ['Home', 'Service Areas', 'Plano, TX'],
            '/service-areas/plano-tx/local-moving' => ['Home', 'Service Areas', 'Plano, TX', 'Local Moving'],
            '/blog/category/packing-guides' => ['Home', 'Blog & Moving Guides', 'Packing Guides'],
            '/blog/pack-a-kitchen' => ['Home', 'Blog & Moving Guides', 'Packing Guides', 'Pack a Kitchen'],
            '/reviews' => ['Home', 'Reviews'],
        ];

        foreach ($trails as $url => $names) {
            $schema = $this->breadcrumbSchema($this->get($url)->assertOk()->getContent());
            $this->assertSame($names, array_column($schema['itemListElement'], 'name'), $url);
        }

        $schema = $this->breadcrumbSchema($this->get('/blog/pack-a-kitchen')->getContent());
        $this->assertSame(url('/blog/category/packing-guides'), $schema['itemListElement'][2]['item']);
        $this->assertSame(url('/blog/pack-a-kitchen'), $schema['itemListElement'][3]['item']);
    }

    public function test_contact_page_gets_contact_form_and_map_and_quote_page_gets_quote_form()
    {
        $contact = $this->get(Page::system(SystemPage::Contact)->publicPath())->assertOk()->getContent();
        $this->assertStringContainsString('action="/forms/contact"', $contact);
        $this->assertStringContainsString('aria-label="Contact details"', $contact);
        $this->assertStringContainsString('<iframe src="https://www.google.com/maps?q=', $contact);
        $this->assertSame(1, substr_count($contact, '<h1'));

        $quote = $this->get('/get-a-quote')->assertOk()->getContent();
        $this->assertStringContainsString('Get your free moving quote', $quote);
        $this->assertStringContainsString('action="/forms/quote"', $quote);
    }

    public function test_empty_company_details_leave_no_broken_links_or_text()
    {
        foreach (['company_name', 'phone', 'email', 'address_street', 'address_city', 'address_state', 'address_zip'] as $key) {
            Settings::set("general.{$key}", null);
        }
        Settings::flush();

        foreach (['/', Page::system(SystemPage::Contact)->publicPath(), '/no-such-page'] as $url) {
            $html = $this->get($url)->getContent();

            $this->assertStringNotContainsString('href="tel:+"', $html, $url);
            $this->assertStringNotContainsString('href="mailto:"', $html, $url);
            $this->assertStringNotContainsString('"PostalAddress"', $html, $url);
            $this->assertStringContainsString(config('app.name'), $html, $url);
        }

        $contact = $this->get(Page::system(SystemPage::Contact)->publicPath())->getContent();
        $this->assertStringNotContainsString('<p class="font-bold">Office</p>', $contact);
        $this->assertStringNotContainsString('<p class="font-bold">Phone</p>', $contact);
    }

    public function test_whatsapp_number_adds_links_and_a_floating_button()
    {
        $this->assertStringNotContainsString('wa.me', $this->get('/services')->getContent());

        Settings::set('general.whatsapp', '(214) 555-0199');
        Settings::set('general.whatsapp_message', 'Hi there & hello');
        Settings::set('general.whatsapp_button', true);
        Settings::flush();

        $href = 'https://wa.me/12145550199?text=Hi%20there%20%26%20hello';
        $home = $this->get('/services')->assertOk()->getContent();
        $this->assertStringContainsString('href="'.$href.'"', $home);
        $this->assertStringContainsString('data-call-location="whatsapp_float"', $home);
        $this->assertStringContainsString('data-call-location="top_bar"><svg', $home);

        $contact = $this->get(Page::system(SystemPage::Contact)->publicPath())->getContent();
        $this->assertStringContainsString('<p class="font-bold">WhatsApp</p>', $contact);

        Settings::set('general.whatsapp_button', false);
        Settings::set('general.whatsapp', '+44 20 7946 0958');
        Settings::set('general.whatsapp_message', null);
        Settings::flush();

        $home = $this->get('/services')->getContent();
        $this->assertStringNotContainsString('whatsapp_float', $home);
        $this->assertStringContainsString('href="https://wa.me/442079460958"', $home);
    }

    public function test_pages_with_their_own_form_section_do_not_get_a_second_one()
    {
        $quote = Page::system(SystemPage::Quote);
        $quote->sections()->create(['type' => 'quote_form', 'data' => ['heading' => 'Our own quote heading'], 'is_visible' => true, 'sort' => 0]);

        $html = $this->get('/get-a-quote')->getContent();
        $this->assertSame(1, substr_count($html, 'action="/forms/quote"'));
        $this->assertStringContainsString('Our own quote heading', $html);
    }

    public function test_area_page_shows_local_reviews()
    {
        $area = Area::factory()->create(['city' => 'Plano', 'state_code' => 'TX', 'slug' => 'plano-tx']);
        Review::factory()->create(['area_id' => $area->id, 'name' => 'Local Lisa', 'is_active' => true]);

        $this->get('/service-areas/plano-tx')->assertOk()->assertSee('What Plano customers say')->assertSee('Local Lisa');
    }

    public function test_areas_index_groups_cities_by_state()
    {
        Area::factory()->create(['city' => 'Plano', 'state_name' => 'Texas', 'state_code' => 'TX', 'slug' => 'plano-tx']);
        Area::factory()->create(['city' => 'Tulsa', 'state_name' => 'Oklahoma', 'state_code' => 'OK', 'slug' => 'tulsa-ok']);

        $html = $this->get('/service-areas')->assertOk()->getContent();

        $this->assertStringContainsString('>Oklahoma</h2>', $html);
        $this->assertStringContainsString('>Texas</h2>', $html);
        $this->assertLessThan(strpos($html, '>Texas</h2>'), strpos($html, '>Oklahoma</h2>'));
        $this->assertStringContainsString('href="/service-areas/tulsa-ok"', $html);
    }

    public function test_service_page_links_to_latest_posts()
    {
        Service::factory()->create(['slug' => 'local-moving']);
        Post::factory()->create(['title' => 'Moving checklist for families']);

        $this->get('/services/local-moving')->assertOk()->assertSee('Moving tips and guides')->assertSee('Moving checklist for families');
    }

    public function test_404_page_is_noindex_with_suggestions_services_and_quote_link()
    {
        Service::factory()->create(['title' => 'Packing Services', 'slug' => 'packing-services']);

        $response = $this->get('/packing-servces-dallas');

        $response->assertNotFound()
            ->assertSee('We couldn’t find that page')
            ->assertSee('Were you looking for')
            ->assertSee('href="/services/packing-services"', false)
            ->assertSee('href="/get-a-quote#quote-form"', false)
            ->assertSee('<meta name="robots" content="noindex,follow">', false);
        $this->assertSame(1, substr_count($response->getContent(), '<h1'));
    }

    public function test_500_page_renders_without_the_database_or_vite()
    {
        Route::get('/__boom', fn () => throw new \RuntimeException('boom'));
        config(['app.debug' => false]);

        $this->get('/__boom')
            ->assertStatus(500)
            ->assertSee('Something went wrong on our side')
            ->assertSee('<meta name="robots" content="noindex,nofollow">', false);
    }
}
