<?php

declare(strict_types=1);

namespace MauticPlugin\EmailToThemeBundle\Form\Type;

use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * "Update a theme from this email": which theme to overwrite.
 * The `themes` option lists the themes that may be updated (ThemeCatalogService::updatableThemes()).
 */
class UpdateThemeType extends AbstractThemeType
{
    protected function addFields(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('target', ChoiceType::class, [
            'label'       => 'friendly.emailtotheme.form.target',
            'label_attr'  => ['class' => 'control-label'],
            'choices'     => array_flip($options['themes']),
            'placeholder' => 'friendly.emailtotheme.form.target.placeholder',
            'attr'        => ['class' => 'form-control', 'tooltip' => 'friendly.emailtotheme.form.target.tooltip'],
            'constraints' => [new NotBlank(message: 'friendly.emailtotheme.error.targetrequired')],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['themes' => []]);
        $resolver->setAllowedTypes('themes', 'array');
    }

    public function getBlockPrefix(): string
    {
        return 'email_to_theme_update';
    }
}
