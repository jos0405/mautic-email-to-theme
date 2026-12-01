<?php

declare(strict_types=1);

namespace MauticPlugin\EmailToThemeBundle\Service;

use Mautic\EmailBundle\Entity\Email;
use MauticPlugin\GrapesJsBuilderBundle\Entity\GrapesJsBuilder;
use MauticPlugin\GrapesJsBuilderBundle\Entity\GrapesJsBuilderRepository;

/**
 * Reads the MJML that the GrapesJS builder saved for an email.
 * Emails built in code mode or with the legacy builder have none.
 */
class MjmlSourceService
{
    public function __construct(
        private readonly GrapesJsBuilderRepository $builders,
    ) {
    }

    public function forEmail(Email $email): ?string
    {
        if (null === $email->getId()) {
            return null;
        }

        $builder = $this->builders->findOneBy(['email' => $email->getId()]);
        if (!$builder instanceof GrapesJsBuilder) {
            return null;
        }

        $mjml = trim((string) $builder->getCustomMjml());

        return $this->isMjml($mjml) ? $mjml : null;
    }

    private function isMjml(string $mjml): bool
    {
        return 1 === preg_match('/^\s*(<\?xml[^>]*>\s*)?<mjml[\s>]/i', $mjml)
            && false !== stripos($mjml, '</mjml>');
    }
}
