<?php

declare(strict_types=1);

namespace App\Form;

use App\Form\Data\VehicleData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class VehicleType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('brand', TextType::class, ['label' => 'form.brand'])
            ->add('model', TextType::class, ['label' => 'form.model'])
            ->add('plate', TextType::class, ['label' => 'form.plate'])
            ->add('seats', IntegerType::class, [
                'label' => 'form.vehicle_seats',
                'attr' => ['min' => 2, 'max' => 9],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => VehicleData::class,
        ]);
    }
}
