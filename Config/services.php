<?php

declare(strict_types=1);

use Mautic\CoreBundle\DependencyInjection\MauticCoreExtension;
use MauticPlugin\EmailToThemeBundle\Integration\EmailToThemeIntegration;
use MauticPlugin\EmailToThemeBundle\Service\RemoteImageService;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\inline_service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;

return function (ContainerConfigurator $configurator): void {
    $services = $configurator->services()
        ->defaults()
        ->autowire()
        ->autoconfigure()
        ->public();

    // On top of MauticCoreExtension::DEFAULT_EXCLUDES (Config, DTO, Entity, Exception, Tests, ...).
    $excludes = [
        'Assets',
        'EmailToThemeBundle.php',
        'Resources',
        'Translations',
    ];

    $services->load('MauticPlugin\\EmailToThemeBundle\\', '../')
        ->exclude('../{'.implode(',', array_merge(MauticCoreExtension::DEFAULT_EXCLUDES, $excludes)).'}');

    // PluginBundle looks the integration up as "mautic.integration.<lowercased file name>";
    // without this alias its settings row is never created.
    $services->alias('mautic.integration.emailtotheme', EmailToThemeIntegration::class);

    // Image addresses come from email content: downloads must refuse private network addresses.
    $services->set(RemoteImageService::class)
        ->arg('$client', inline_service(NoPrivateNetworkHttpClient::class)->args([service('http_client')]));
};
