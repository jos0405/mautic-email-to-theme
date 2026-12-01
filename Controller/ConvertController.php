<?php

declare(strict_types=1);

namespace MauticPlugin\EmailToThemeBundle\Controller;

use Mautic\CoreBundle\Controller\FormController;
use Mautic\EmailBundle\Controller\EmailController;
use Mautic\EmailBundle\Entity\Email;
use Mautic\EmailBundle\Model\EmailModel;
use MauticPlugin\EmailToThemeBundle\DTO\ConversionRequest;
use MauticPlugin\EmailToThemeBundle\DTO\ConversionResult;
use MauticPlugin\EmailToThemeBundle\Exception\ThemeWriteException;
use MauticPlugin\EmailToThemeBundle\Form\Type\NewThemeType;
use MauticPlugin\EmailToThemeBundle\Form\Type\UpdateThemeType;
use MauticPlugin\EmailToThemeBundle\Service\AssetCollectorService;
use MauticPlugin\EmailToThemeBundle\Service\MjmlSourceService;
use MauticPlugin\EmailToThemeBundle\Service\SettingsService;
use MauticPlugin\EmailToThemeBundle\Service\ThemeCatalogService;
use MauticPlugin\EmailToThemeBundle\Service\ThemeWriterService;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Save as new theme" and "Update theme" pages for one email. Each mode has its own route and form.
 */
class ConvertController extends FormController
{
    private const MAX_LISTED_SKIPS = 5;

    public function newAction(
        Request $request,
        EmailModel $emailModel,
        SettingsService $settings,
        MjmlSourceService $mjmlSource,
        AssetCollectorService $collector,
        ThemeWriterService $writer,
        int $emailId,
    ): Response {
        if (!$settings->isEnabled()) {
            return $this->notFound();
        }

        $email = $this->loadEmail($emailModel, $emailId, 'core:themes:create');
        if ($email instanceof Response) {
            return $email;
        }

        $mjml = $mjmlSource->forEmail($email);
        if (null === $mjml) {
            return $this->redirectToEmail($email, [['type' => 'error', 'msg' => 'friendly.emailtotheme.error.nomjml']]);
        }

        $action = $this->generateUrl('mautic_email_to_theme_new', ['emailId' => $email->getId()]);
        $form   = $this->formFactory->create(NewThemeType::class, [
            'name' => mb_substr((string) $email->getName(), 0, NewThemeType::MAX_NAME_LENGTH),
        ], ['action' => $action]);

        return $this->handle($request, $form, $email, $mjml, ConversionRequest::MODE_NEW, $action, $collector, $writer);
    }

    public function updateAction(
        Request $request,
        EmailModel $emailModel,
        SettingsService $settings,
        MjmlSourceService $mjmlSource,
        AssetCollectorService $collector,
        ThemeWriterService $writer,
        ThemeCatalogService $catalog,
        int $emailId,
    ): Response {
        if (!$settings->isEnabled()) {
            return $this->notFound();
        }

        $email = $this->loadEmail($emailModel, $emailId, 'core:themes:edit');
        if ($email instanceof Response) {
            return $email;
        }

        $mjml = $mjmlSource->forEmail($email);
        if (null === $mjml) {
            return $this->redirectToEmail($email, [['type' => 'error', 'msg' => 'friendly.emailtotheme.error.nomjml']]);
        }

        $themes = $catalog->updatableThemes();
        if ([] === $themes) {
            return $this->redirectToEmail($email, [['type' => 'error', 'msg' => 'friendly.emailtotheme.error.nothingtoupdate']]);
        }

        $action = $this->generateUrl('mautic_email_to_theme_update', ['emailId' => $email->getId()]);
        $form   = $this->formFactory->create(UpdateThemeType::class, [], ['action' => $action, 'themes' => $themes]);

        return $this->handle($request, $form, $email, $mjml, ConversionRequest::MODE_UPDATE, $action, $collector, $writer);
    }

    /**
     * The email, or the response to return instead (not found, or redirect).
     * Throws when the user may not view the email or lacks the theme permission.
     */
    private function loadEmail(EmailModel $emailModel, int $emailId, string $themePermission): Email|Response
    {
        $email = $emailModel->getEntity($emailId);
        if (!$email instanceof Email || null === $email->getId()) {
            return $this->redirectToEmail(null, [[
                'type'    => 'error',
                'msg'     => 'mautic.email.error.notfound',
                'msgVars' => ['%id%' => $emailId],
            ]]);
        }

        if (!$this->security->hasEntityAccess('email:emails:viewown', 'email:emails:viewother', $email->getCreatedBy())
            || !$this->security->isGranted($themePermission)) {
            $this->throwAccessDenied();
        }

        return $email;
    }

    /**
     * @param FormInterface<array<string, mixed>> $form
     */
    private function handle(
        Request $request,
        FormInterface $form,
        Email $email,
        string $mjml,
        string $mode,
        string $action,
        AssetCollectorService $collector,
        ThemeWriterService $writer,
    ): Response {
        if ($request->isMethod('POST')) {
            if ($this->isFormCancelled($form)) {
                return $this->redirectToEmail($email);
            }

            if ($this->isFormValid($form)) {
                $data       = $form->getData();
                $thumbnail  = $data['thumbnail'] ?? null;
                $conversion = new ConversionRequest(
                    $mode,
                    trim((string) ($data['name'] ?? '')),
                    isset($data['target']) ? (string) $data['target'] : null,
                    $thumbnail instanceof UploadedFile ? $thumbnail->getPathname() : null,
                    (int) $email->getId(),
                    (string) $email->getName(),
                );

                try {
                    $result = $writer->write($conversion, $mjml, $collector->collect($mjml));

                    return $this->redirectToEmail($email, $this->resultFlashes($result));
                } catch (ThemeWriteException $e) {
                    $form->addError(new FormError($this->translator->trans($e->getMessage(), $e->getParameters(), 'flashes')));
                }
            }
        }

        return $this->delegateView([
            'viewParameters'  => [
                'form'  => $form->createView(),
                'email' => $email,
                'mode'  => $mode,
            ],
            'contentTemplate' => '@EmailToTheme/Convert/form.html.twig',
            'passthroughVars' => [
                'activeLink'    => '#mautic_email_index',
                'route'         => $action,
                'mauticContent' => 'emailToTheme',
            ],
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function resultFlashes(ConversionResult $result): array
    {
        $flashes = [[
            'type'    => 'notice',
            'msg'     => $result->created ? 'friendly.emailtotheme.notice.created' : 'friendly.emailtotheme.notice.updated',
            'msgVars' => [
                '%name%'   => htmlspecialchars($result->name, ENT_QUOTES),
                '%count%'  => $result->copiedImages,
                '%url%'    => $this->generateUrl('mautic_themes_index'),
                '%backup%' => htmlspecialchars(basename((string) $result->backupPath), ENT_QUOTES),
            ],
        ]];

        $listed = 0;
        foreach ($result->skipped as $url => $reason) {
            if (++$listed > self::MAX_LISTED_SKIPS) {
                $flashes[] = [
                    'type'    => 'warning',
                    'msg'     => 'friendly.emailtotheme.warning.moreskipped',
                    'msgVars' => ['%count%' => count($result->skipped) - self::MAX_LISTED_SKIPS],
                ];
                break;
            }
            $flashes[] = [
                'type'    => 'warning',
                'msg'     => 'friendly.emailtotheme.warning.skipped',
                'msgVars' => [
                    '%url%'    => htmlspecialchars(mb_strimwidth($url, 0, 120, '…'), ENT_QUOTES),
                    '%reason%' => $this->translator->trans($reason, [], 'flashes'),
                ],
            ];
        }

        return $flashes;
    }

    /**
     * @param list<array<string, mixed>> $flashes
     */
    private function redirectToEmail(?Email $email, array $flashes = []): Response
    {
        if (null === $email) {
            return $this->postActionRedirect([
                'returnUrl'       => $this->generateUrl('mautic_email_index'),
                'contentTemplate' => EmailController::class.'::indexAction',
                'passthroughVars' => ['activeLink' => '#mautic_email_index', 'mauticContent' => 'email'],
                'flashes'         => $flashes,
            ]);
        }

        return $this->postActionRedirect([
            'returnUrl'       => $this->generateUrl('mautic_email_action', ['objectAction' => 'view', 'objectId' => $email->getId()]),
            'contentTemplate' => EmailController::class.'::viewAction',
            'viewParameters'  => ['objectId' => $email->getId()],
            'passthroughVars' => ['activeLink' => '#mautic_email_index', 'mauticContent' => 'email'],
            'flashes'         => $flashes,
        ]);
    }
}
