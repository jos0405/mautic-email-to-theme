<?php

declare(strict_types=1);

namespace MauticPlugin\EmailToThemeBundle\Form\Type;

use Mautic\CoreBundle\Form\Type\FormButtonsType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\File;

/**
 * Fields both "Save as theme" forms share: the thumbnail and the buttons.
 * NewThemeType and UpdateThemeType add their own fields in addFields().
 *
 * @extends AbstractType<array<string, mixed>>
 */
abstract class AbstractThemeType extends AbstractType
{
    /**
     * @param array<string, mixed> $options
     */
    abstract protected function addFields(FormBuilderInterface $builder, array $options): void;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $this->addFields($builder, $options);

        $builder->add('thumbnail', FileType::class, [
            'label'       => 'friendly.emailtotheme.form.thumbnail',
            'label_attr'  => ['class' => 'control-label'],
            'required'    => false,
            'attr'        => [
                'class'   => 'form-control',
                'accept'  => 'image/png,image/jpeg,image/gif,image/webp',
                'tooltip' => 'friendly.emailtotheme.form.thumbnail.tooltip',
            ],
            'constraints' => [new File(maxSize: '5M', mimeTypes: ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], mimeTypesMessage: 'friendly.emailtotheme.error.thumbnail')],
        ]);

        $builder->add('buttons', FormButtonsType::class, [
            'apply_text' => false,
            'save_text'  => 'friendly.emailtotheme.form.save',
            'save_icon'  => 'ri-palette-line',
        ]);
    }
}
