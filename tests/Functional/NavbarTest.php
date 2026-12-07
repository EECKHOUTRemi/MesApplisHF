<?php

namespace App\Tests\Functional;

/**
 * Navbar principale : visible aussi des visiteurs anonymes (avec connexion / inscription
 * à la place des icônes personnelles), MonPoids renvoyant alors vers sa page vitrine.
 */
class NavbarTest extends AppWebTestCase
{
    public function testAnonymousSeesTheNavbarWithLoginLinks(): void
    {
        $this->client->request('GET', '/macuisine');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('#mainNavbar a[href*="/login"]');
        $this->assertSelectorExists('#mainNavbar a[href*="/register"]');
        $this->assertSelectorExists('#mainNavbar a[href$="/macuisine"]');
        // Pas d'icônes réservées aux membres.
        $this->assertSelectorNotExists('#profileDropdown');
        $this->assertSelectorNotExists('#mainNavbar a[href$="/friends"]');
        $this->assertSelectorNotExists('#mainNavbar a[href$="/friends/chat"]');
    }

    public function testAnonymousMonPoidsLinkPointsToItsPresentationPage(): void
    {
        $this->client->request('GET', '/macuisine');

        $this->assertSelectorExists('#mainNavbar a[href$="/discover/monpoids"]');
        $this->assertSelectorNotExists('#mainNavbar a[href$="/monpoids"]:not([href$="/discover/monpoids"])');
    }

    public function testMonPoidsPresentationOffersLoginAndRegistration(): void
    {
        $crawler = $this->client->request('GET', '/discover/monpoids');

        $this->assertResponseIsSuccessful();
        // Une seule barre : celle des pages vitrine, pas la navbar principale en plus.
        $this->assertSelectorNotExists('#mainNavbar');
        $this->assertGreaterThan(1, $crawler->filter('main a[href*="/login"]')->count());
        $this->assertGreaterThan(1, $crawler->filter('main a[href*="/register"]')->count());
    }

    public function testPresentationNavbarOpensMaCuisineDirectly(): void
    {
        $crawler = $this->client->request('GET', '/discover');

        $this->assertResponseIsSuccessful();
        $this->assertSame('/macuisine', $crawler->filter('#brochureNavbar a')->eq(0)->attr('href'));
        $this->assertSelectorExists('#brochureNavbar a[href$="/discover/monpoids"]');
    }

    public function testLoggedUserMonPoidsLinkOpensTheApp(): void
    {
        $this->login($this->createUser());

        $this->client->request('GET', '/macuisine');

        $this->assertSelectorExists('#profileDropdown');
        $this->assertSelectorExists('#mainNavbar a[href$="/monpoids"]');
        $this->assertSelectorNotExists('#mainNavbar a[href$="/discover/monpoids"]');
        $this->assertSelectorNotExists('#mainNavbar a[href*="/register"]');
    }
}
