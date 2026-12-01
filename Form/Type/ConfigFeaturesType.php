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

        $defaultBackupDir = $this->settings->getDefaultBackupDir();
        $canChangeBackupDir = $this->settings->canChangeBackupDir();

        // Without the env variable the field is read-only, and PRE_SET_DATA / PRE_SUBMIT below
        // pin it to the default, so a hand-made POST cannot change it either.
        $builder->add(SettingsService::BACKUP_DIR, TextType::class, [
            'label'       => 'friendly.emailtotheme.config.backupdir',
            'label_attr'  => ['class' => 'control-label'],
            'help'        => $canChangeBackupDir ? 'friendly.emailtotheme.config.backupdir.help' : 'friendly.emailtotheme.config.backupdir.locked',
            'help_translation_parameters' => [
                '%default%' => $defaultBackupDir,
                '%env%'     => SettingsService::ENV_ALLOW_BACKUP_DIR_CHANGE,
            ],
            'attr'        => [
                'class'       => 'form-control',
                'placeholder' => $defaultBackupDir,
                'tooltip'     => 'friendly.emailtotheme.config.backupdir.tooltip',
            ] + ($canChangeBackupDir ? [] : ['readonly' => 'readonly']),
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
        $builder->addEventListener(FormEvents::PRE_SET_DATA, static function (FormEvent $event) use ($defaultBackupDir, $canChangeBackupDir): void {
            $data = (is_array($event->getData()) ? $event->getData() : []) + [
                SettingsService::MAX_IMAGE_SIZE => SettingsService::DEFAULT_MAX_IMAGE_SIZE,
                SettingsService::FETCH_REMOTE   => (int) SettingsService::DEFAULT_FETCH_REMOTE,
                SettingsService::BACKUP_DIR     => $defaultBackupDir,
            ];
            if (!$canChangeBackupDir) {
                $data[SettingsService::BACKUP_DIR] = $defaultBackupDir;
            }
            $event->setData($data);
        });

        if (!$canChangeBackupDir) {
            $builder->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event) use ($defaultBackupDir): void {
                $data = $event->getData();
                if (is_array($data)) {
                    $data[SettingsService::BACKUP_DIR] = $defaultBackupDir;
                    $event->setData($data);
                }
            });
        }
    }
}
