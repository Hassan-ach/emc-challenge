<?php

declare(strict_types=1);

namespace App\Form;

use App\Form\Data\BookingData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class BookingType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('fromPosition', IntegerType::class, [
                'label' => 'Embarquement (position)',
            ])
            ->add('toPosition', IntegerType::class, [
                'label' => 'Descente (position)',
            ])
            ->add('seats', IntegerType::class, [
                'label' => 'Places',
                'attr' => ['min' => 1, 'max' => 4],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => BookingData::class,
        ]);
    }
}
