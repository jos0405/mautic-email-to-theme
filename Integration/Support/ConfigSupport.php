<?php

declare(strict_types=1);

namespace MauticPlugin\EmailToThemeBundle\Integration\Support;

use Mautic\IntegrationsBundle\Integration\DefaultConfigFormTrait;
use Mautic\IntegrationsBundle\Integration\Interfaces\ConfigFormFeatureSettingsInterface;
use Mautic\IntegrationsBundle\Integration\Interfaces\ConfigFormInterface;
use MauticPlugin\EmailToThemeBundle\Form\Type\ConfigFeaturesType;
use MauticPlugin\EmailToThemeBundle\Integration\EmailToThemeIntegration;

/**
 * Adds the Features tab (ConfigFeaturesType) to the integration's settings window.
 */
final class ConfigSupport extends EmailToThemeIntegration implements ConfigFormInterface, ConfigFormFeatureSettingsInterface
{
    use DefaultConfigFormTrait;

    public function getFeatureSettingsConfigFormName(): string
    {
        return ConfigFeaturesType::class;
    }
}
