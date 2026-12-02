<?php

declare(strict_types=1);

namespace App\Tests\Service\Settings;

use App\Entity\PlatformSetting;
use App\Service\Settings\SettingsService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class SettingsServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private SettingsService $service;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $this->em = $container->get(EntityManagerInterface::class);
        $this->service = new SettingsService($this->em);
        $this->seedSettings();
    }

    protected function tearDown(): void
    {
        self::ensureKernelShutdown();
    }

    public function testUpdateChangesEverySettingAndStampsTheTimestamp(): void
    {
        $before = $this->em->find(PlatformSetting::class, 1);

        $updated = $this->service->update(
            suggestedPricePerKm: '0.35',
            minPricePerKm: '0.15',
            maxPricePerKm: '1.20',
            timeMarginMinutes: 20,
            autoCompleteAfterMinutes: 90,
            now: new \DateTimeImmutable('2026-12-02 12:00:00', new \DateTimeZone('UTC'))
        );

        self::assertSame('0.350', $updated->getSuggestedPricePerKm());
        self::assertSame('0.150', $updated->getMinPricePerKm());
        self::assertSame('1.200', $updated->getMaxPricePerKm());
        self::assertSame(20, $updated->getTimeMarginMinutes());
        self::assertSame(90, $updated->getAutoCompleteAfterMinutes());
        self::assertSame('2026-12-02 12:00:00', $updated->getUpdatedAt()->format('Y-m-d H:i:s'));
        self::assertSame($before->getId(), $updated->getId());
    }

    public function testUpdateRefusesAMinimumAboveTheMaximum(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('The minimum price per km cannot exceed the maximum');
        $this->service->update('0.35', '1.50', '1.20', 20, 90);
    }

    public function testUpdateRefusesANonPositiveSuggestedPrice(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The suggested price per km must be positive');
        $this->service->update('0.00', '0.15', '1.20', 20, 90);
    }

    public function testUpdateRefusesAZeroMinimum(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service->update('0.35', '0', '1.20', 20, 90);
    }

    public function testUpdateRefusesANonNumericPrice(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service->update('cheap', '0.15', '1.20', 20, 90);
    }

    public function testUpdateRefusesANegativeTimeMargin(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The display margin must be at least 0 minutes');
        $this->service->update('0.35', '0.15', '1.20', -1, 90);
    }

    public function testUpdateRefusesANegativeGracePeriod(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The automatic completion delay must be at least 0 minutes');
        $this->service->update('0.35', '0.15', '1.20', 20, -1);
    }

    public function testUpdateRefusesAPriceAboveTheColumnCapacity(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service->update('0.35', '0.15', '1000.000', 20, 90);
    }

    private function seedSettings(): void
    {
        if ($this->em->find(PlatformSetting::class, 1) === null) {
            $this->em->persist(PlatformSetting::defaults());
            $this->em->flush();
        }
    }
}
