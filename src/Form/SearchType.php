<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\City;
use App\Form\Data\SearchData;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class SearchType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('departure', EntityType::class, [
                'class' => City::class,
                'choice_label' => 'name',
                'placeholder' => 'Ville de départ',
                'label' => 'Départ',
            ])
            ->add('arrival', EntityType::class, [
                'class' => City::class,
                'choice_label' => 'name',
                'placeholder' => 'Ville d’arrivée',
                'label' => 'Arrivée',
            ])
            ->add('date', DateType::class, [
                'widget' => 'single_text',
                'label' => 'Date',
                'view_timezone' => 'Africa/Casablanca',
                'model_timezone' => 'Africa/Casablanca',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SearchData::class,
            'method' => 'GET',
            'csrf_protection' => false,
        ]);
    }

    public function getBlockPrefix(): string
    {
        return '';
    }
}
