<?php

declare(strict_types=1);

namespace MauticPlugin\EmailToThemeBundle\Form\Type;

use Mautic\CoreBundle\Form\Type\YesNoButtonGroupType;
use MauticPlugin\EmailToThemeBundle\Service\SettingsService;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Range;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Settings > Plugins > Email to Theme > Features. Stored by the integration framework and read
 * by SettingsService.
 *
 * @extends AbstractType<array<string, mixed>>
 */
class ConfigFeaturesType extends AbstractType
{
    public function __construct(
        private readonly SettingsService $settings,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add(SettingsService::MAX_IMAGE_SIZE, IntegerType::class, [
            'label'       => 'friendly.emailtotheme.config.maximagesize',
            'label_attr'  => ['class' => 'control-label'],
            'attr'        => [
                'class'   => 'form-control',
                'min'     => 1,
                'max'     => 50,
                'tooltip' => 'friendly.emailtotheme.config.maximagesize.tooltip',
            ],
            'constraints' => [new NotBlank(), new Range(min: 1, max: 50)],
        ]);

        $builder->add(SettingsService::FETCH_REMOTE, YesNoButtonGroupType::class, [
            'label' => 'friendly.emailtotheme.config.fetchremote',
            'attr'  => ['tooltip' => 'friendly.emailtotheme.config.fetchremote.tooltip'],
        ]);

        $builder->add(SettingsService::BACKUP_DIR, TextType::class, [
            'label'       => 'friendly.emailtotheme.config.backupdir',
            'label_attr'  => ['class' => 'control-label'],
            'help'        => 'friendly.emailtotheme.config.backupdir.help',
            'help_translation_parameters' => ['%default%' => $this->settings->getDefaultBackupDir()],
            'attr'        => [
                'class'       => 'form-control',
                'placeholder' => $this->settings->getDefaultBackupDir(),
                'tooltip'     => 'friendly.emailtotheme.config.backupdir.tooltip',
            ],
            'constraints' => [
                new NotBlank(),
                new Length(max: 255),
                new Callback(static function (mixed $value, ExecutionContextInterface $context): void {
                    if (is_string($value) && '' !== trim($value) && !Path::isAbsolute(trim($value))) {
                        $context->addViolation('friendly.emailtotheme.error.backupdirabsolute');
                    }
                }),
            ],
        ]);

        // Prefill defaults only when nothing is stored yet. The fields' `data` option would
        // overwrite the saved values every time the form is shown.
        $defaultBackupDir = $this->settings->getDefaultBackupDir();
        $builder->addEventListener(FormEvents::PRE_SET_DATA, static function (FormEvent $event) use ($defaultBackupDir): void {
            $data = $event->getData();
            $event->setData((is_array($data) ? $data : []) + [
                SettingsService::MAX_IMAGE_SIZE => SettingsService::DEFAULT_MAX_IMAGE_SIZE,
                SettingsService::FETCH_REMOTE   => (int) SettingsService::DEFAULT_FETCH_REMOTE,
                SettingsService::BACKUP_DIR     => $defaultBackupDir,
            ]);
        });
    }
}
