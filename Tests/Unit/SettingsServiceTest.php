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
    protected function setUp(): void
    {
        $_ENV[SettingsService::ENV_ALLOW_BACKUP_DIR_CHANGE] = 'true';
    }

    protected function tearDown(): void
    {
        unset($_ENV[SettingsService::ENV_ALLOW_BACKUP_DIR_CHANGE]);
    }

    public function testStoredBackupDirIsIgnoredWithoutTheEnvVariable(): void
    {
        $settings = $this->settings(true, ['backup_dir' => '/backups/themes']);

        foreach ([null, 'false', '0', 'nope'] as $value) {
            if (null === $value) {
                unset($_ENV[SettingsService::ENV_ALLOW_BACKUP_DIR_CHANGE]);
            } else {
                $_ENV[SettingsService::ENV_ALLOW_BACKUP_DIR_CHANGE] = $value;
            }
            $this->assertFalse($settings->canChangeBackupDir());
            $this->assertSame(SettingsService::DEFAULT_BACKUP_DIR, $settings->getBackupDir());
        }

        $_ENV[SettingsService::ENV_ALLOW_BACKUP_DIR_CHANGE] = '1';
        $this->assertTrue($settings->canChangeBackupDir());
        $this->assertSame('/backups/themes', $settings->getBackupDir());
    }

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
