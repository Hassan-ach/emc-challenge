<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class SeatsStepperType extends AbstractType
{
    public function getParent(): string
    {
        return IntegerType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'seats_stepper';
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'min' => 1,
            'max' => 4,
        ]);
        $resolver->setAllowedTypes('min', 'int');
        $resolver->setAllowedTypes('max', 'int');
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['attr']['min'] = $options['min'];
        $view->vars['attr']['max'] = $options['max'];
        $view->vars['attr']['class'] = trim(($view->vars['attr']['class'] ?? '').' qty-stepper-input');
    }
}