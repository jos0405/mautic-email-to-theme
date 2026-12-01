<?php

declare(strict_types=1);

namespace MauticPlugin\EmailToThemeBundle\Tests\Unit;

use Mautic\IntegrationsBundle\Exception\IntegrationNotFoundException;
use Mautic\IntegrationsBundle\Helper\IntegrationsHelper;
use Mautic\IntegrationsBundle\Integration\Interfaces\IntegrationInterface;
use Mautic\PluginBundle\Entity\Integration;
use MauticPlugin\EmailToThemeBundle\Service\SettingsService;
use PHPUnit\Framework\TestCase;

final class SettingsServiceTest extends TestCase
{
    public function testDefaultsWhenTheIntegrationIsMissing(): void
    {
        $helper = $this->createMock(IntegrationsHelper::class);
        $helper->method('getIntegration')->willThrowException(new IntegrationNotFoundException());
        $settings = new SettingsService($helper);

        $this->assertFalse($settings->isEnabled());
        $this->assertSame(5 * 1024 * 1024, $settings->getMaxImageBytes());
        $this->assertTrue($settings->canFetchRemote());
        $this->assertSame('/var/www/html/mautic/var/email-to-theme-backups', $settings->getBackupDir());
    }

    public function testReadsStoredSettings(): void
    {
        $settings = $this->settings(true, ['max_image_size' => '2', 'fetch_remote' => 0, 'backup_dir' => '/backups/themes/']);

        $this->assertTrue($settings->isEnabled());
        $this->assertSame(2 * 1024 * 1024, $settings->getMaxImageBytes());
        $this->assertFalse($settings->canFetchRemote());
        $this->assertSame('/backups/themes', $settings->getBackupDir());
    }

    public function testInvalidValuesFallBackToDefaults(): void
    {
        $settings = $this->settings(false, ['max_image_size' => '-3', 'fetch_remote' => '', 'backup_dir' => '  ']);

        $this->assertFalse($settings->isEnabled());
        $this->assertSame(5 * 1024 * 1024, $settings->getMaxImageBytes());
        $this->assertTrue($settings->canFetchRemote());
        $this->assertSame('/var/www/html/mautic/var/email-to-theme-backups', $settings->getBackupDir());
    }

    public function testRelativeBackupDirFallsBackToTheDefault(): void
    {
        $settings = $this->settings(true, ['backup_dir' => 'backups']);

        $this->assertSame('/var/www/html/mautic/var/email-to-theme-backups', $settings->getBackupDir());
        $this->assertSame('/var/www/html/mautic/var/email-to-theme-backups', $settings->getDefaultBackupDir());
    }

    /**
     * @param array<string, mixed> $values
     */
    private function settings(bool $published, array $values): SettingsService
    {
        $entity = new Integration();
        $entity->setIsPublished($published);
        $entity->setFeatureSettings(['integration' => $values]);

        $integration = $this->createMock(IntegrationInterface::class);
        $integration->method('getIntegrationConfiguration')->willReturn($entity);

        $helper = $this->createMock(IntegrationsHelper::class);
        $helper->method('getIntegration')->willReturn($integration);

        return new SettingsService($helper);
    }
}
