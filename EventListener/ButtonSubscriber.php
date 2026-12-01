<?php

declare(strict_types=1);

namespace MauticPlugin\EmailToThemeBundle\EventListener;

use Mautic\CoreBundle\CoreEvents;
use Mautic\CoreBundle\Event\CustomButtonEvent;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\CoreBundle\Twig\Helper\ButtonHelper;
use Mautic\EmailBundle\Entity\Email;
use MauticPlugin\EmailToThemeBundle\Service\MjmlSourceService;
use MauticPlugin\EmailToThemeBundle\Service\SettingsService;
use MauticPlugin\EmailToThemeBundle\Service\ThemeCatalogService;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Adds "Save as new theme" and "Update theme" to the actions of an email's detail page,
 * for emails with MJML only, when the integration is published.
 */
class ButtonSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly CorePermissions $security,
        private readonly SettingsService $settings,
        private readonly MjmlSourceService $mjmlSource,
        private readonly ThemeCatalogService $catalog,
        private readonly RouterInterface $router,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            CoreEvents::VIEW_INJECT_CUSTOM_BUTTONS => ['injectViewButtons', 0],
        ];
    }

    public function injectViewButtons(CustomButtonEvent $event): void
    {
        if (!str_contains((string) $event->getRoute(), 'mautic_email_action')
            || !$event->checkLocationContext(ButtonHelper::LOCATION_PAGE_ACTIONS)) {
            return;
        }

        $email = $event->getItem();
        if (!$email instanceof Email || null === $email->getId()) {
            return;
        }

        $canCreate = $this->security->isGranted('core:themes:create');
        $canUpdate = $this->security->isGranted('core:themes:edit');
        if (!$canCreate && !$canUpdate) {
            return;
        }

        if (!$this->settings->isEnabled() || null === $this->mjmlSource->forEmail($email)) {
            return;
        }

        if ($canCreate) {
            $this->addButton($event, 'mautic_email_to_theme_new', (int) $email->getId(), 'friendly.emailtotheme.button.new', -10);
        }
        if ($canUpdate && [] !== $this->catalog->updatableThemes()) {
            $this->addButton($event, 'mautic_email_to_theme_update', (int) $email->getId(), 'friendly.emailtotheme.button.update', -11);
        }
    }

    private function addButton(CustomButtonEvent $event, string $route, int $emailId, string $label, int $priority): void
    {
        $event->addButton(
            [
                'attr' => [
                    'href'        => $this->router->generate($route, ['emailId' => $emailId]),
                    'data-toggle' => 'ajax',
                ],
                'btnText'   => $this->translator->trans($label),
                'iconClass' => 'ri-palette-line',
                'priority'  => $priority,
            ],
            ButtonHelper::LOCATION_PAGE_ACTIONS
        );
    }
}
