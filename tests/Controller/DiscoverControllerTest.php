<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class DiscoverControllerTest extends WebTestCase {
    public function testIndex(): void {
        $client = static::createClient();
        $client->request('GET', '/discover');

        self::assertResponseIsSuccessful();
    }
}
