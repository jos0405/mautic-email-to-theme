<?php

declare(strict_types=1);

namespace MauticPlugin\EmailToThemeBundle\Form\Type;

use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * "Save as new theme": the theme name; the folder name is made from it.
 */
class NewThemeType extends AbstractThemeType
{
    public const MAX_NAME_LENGTH = 100;

    protected function addFields(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('name', TextType::class, [
            'label'       => 'friendly.emailtotheme.form.name',
            'label_attr'  => ['class' => 'control-label'],
            'attr'        => [
                'class'     => 'form-control',
                'maxlength' => self::MAX_NAME_LENGTH,
                'tooltip'   => 'friendly.emailtotheme.form.name.tooltip',
            ],
            'constraints' => [
                new NotBlank(message: 'friendly.emailtotheme.error.namerequired', normalizer: 'trim'),
                new Length(max: self::MAX_NAME_LENGTH),
            ],
        ]);
    }

    public function getBlockPrefix(): string
    {
        return 'email_to_theme_new';
    }
}
