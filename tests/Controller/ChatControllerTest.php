<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ChatControllerTest extends WebTestCase {
    public function testIndex(): void {
        $client = ChatControllerTest::createClient();
        $client->request('GET', '/chat');

        self::assertResponseIsSuccessful();
    }
}
