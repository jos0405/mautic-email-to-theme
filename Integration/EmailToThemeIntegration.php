<?php

declare(strict_types=1);

namespace MauticPlugin\EmailToThemeBundle\Integration;

use Mautic\IntegrationsBundle\Integration\BasicIntegration;
use Mautic\IntegrationsBundle\Integration\ConfigurationTrait;
use Mautic\IntegrationsBundle\Integration\Interfaces\BasicInterface;

/**
 * The plugin's card on Settings > Plugins. Publishing it switches the plugin on; its Features tab
 * holds the settings (Support\ConfigSupport, read by Service\SettingsService).
 *
 * Not published on install: an admin enables it.
 */
class EmailToThemeIntegration extends BasicIntegration implements BasicInterface
{
    use ConfigurationTrait;

    /**
     * Must match the file name minus "Integration.php": PluginBundle stores the integration row
     * under that name when it discovers this class.
     */
    public const NAME = 'EmailToTheme';

    public const DISPLAY_NAME = 'Email to Theme';

    public function getName(): string
    {
        return self::NAME;
    }

    public function getDisplayName(): string
    {
        return self::DISPLAY_NAME;
    }

    public function getIcon(): string
    {
        return 'plugins/EmailToThemeBundle/Assets/img/icon.png';
    }
}
