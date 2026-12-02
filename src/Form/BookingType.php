<?php

declare(strict_types=1);

namespace App\Form;

use App\Form\Data\BookingData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class BookingType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('fromPosition', ChoiceType::class, [
                'label' => 'form.boarding',
                'choices' => $options['boarding_choices'],
                'choice_translation_domain' => false,
            ])
            ->add('toPosition', ChoiceType::class, [
                'label' => 'form.dropoff',
                'choices' => $options['dropoff_choices'],
                'choice_translation_domain' => false,
            ])
            ->add('seats', SeatsStepperType::class, [
                'label' => 'form.seats',
                'min' => 1,
                'max' => $options['max_seats'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => BookingData::class,
            'max_seats' => 4,
        ]);
        $resolver->setRequired(['boarding_choices', 'dropoff_choices']);
        $resolver->setAllowedTypes('boarding_choices', 'array');
        $resolver->setAllowedTypes('dropoff_choices', 'array');
        $resolver->setAllowedTypes('max_seats', 'int');
    }
}