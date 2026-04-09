<?php

declare(strict_types=1);

namespace App\Tests\Command;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class CreateDemoUsersCommandTest extends KernelTestCase
{
    public function testDryRunDisplaysPreviewWithoutWriting(): void
    {
        self::bootKernel();

        $application = new Application(self::$kernel);
        $command = $application->find('app:create-demo-users');

        $tester = new CommandTester($command);
        $exitCode = $tester->execute([
            '--count' => '2',
            '--gallery' => '1',
            '--dry-run' => true,
        ]);

        $display = $tester->getDisplay();

        self::assertSame(0, $exitCode);
        self::assertStringContainsString('Génération de comptes de démonstration', $display);
        self::assertStringContainsString('Prévisualisation', $display);
        self::assertStringContainsString('cupido.test', $display);
        self::assertStringContainsString('demo12345', $display);
    }
}
