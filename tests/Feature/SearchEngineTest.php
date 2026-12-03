<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearchEngineTest extends TestCase
{
    use RefreshDatabase;

    public function test_sitemap_lists_only_the_public_pages(): void
    {
        $response = $this->get('/sitemap.xml');

        $response->assertOk();
        $this->assertStringStartsWith('application/xml', $response->headers->get('Content-Type'));
        $xml = simplexml_load_string($response->getContent());
        $this->assertNotFalse($xml);

        $locs = [];
        foreach ($xml->url as $url) {
            $locs[] = (string) $url->loc;
        }

        $this->assertSame([route('index'), route('register'), route('login'), route('terms')], $locs);
    }

    public function test_landing_page_has_a_description_and_link_preview(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('<meta name="description"', false);
        $response->assertSee('<link rel="canonical" href="'.url('/').'">', false);
        $response->assertSee('<meta property="og:image"', false);
        $response->assertSee('{"@context":"https://schema.org","@type":"WebSite","name":"MangroveMap"', false);
        $response->assertSee('{"@context":"https://schema.org","@type":"WebApplication"', false);
        $response->assertDontSee('$__contextArgs', false);
        $response->assertSee('<title>MangroveMap — Mangrove Mapping in Southern Leyte, Philippines</title>', false);
    }
}
