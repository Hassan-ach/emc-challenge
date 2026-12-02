<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\City;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Form\Data\TripPublishData;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class TripPublishType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var User $driver */
        $driver = $options['driver'];

        $builder
            ->add('vehicle', EntityType::class, [
                'class' => Vehicle::class,
                'choice_label' => static fn (Vehicle $vehicle): string => (string) $vehicle,
                'query_builder' => static fn (EntityRepository $repository) => $repository
                    ->createQueryBuilder('v')
                    ->where('v.owner = :owner')
                    ->setParameter('owner', $driver->getId())
                    ->orderBy('v.plate', 'ASC'),
                'label' => 'form.vehicle',
            ])
            ->add('departureCity', EntityType::class, [
                'class' => City::class,
                'choice_label' => 'name',
                'label' => 'form.departure',
                'placeholder' => 'search.placeholder_from',
            ])
            ->add('arrivalCity', EntityType::class, [
                'class' => City::class,
                'choice_label' => 'name',
                'label' => 'form.arrival',
                'placeholder' => 'search.placeholder_to',
            ])
            ->add('intermediateCities', CollectionType::class, [
                'entry_type' => EntityType::class,
                'entry_options' => [
                    'class' => City::class,
                    'choice_label' => 'name',
                    'placeholder' => 'form.intermediate_placeholder',
                    'required' => false,
                    'label' => false,
                ],
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'required' => false,
                'label' => 'form.intermediate_stops',
            ])
            ->add('departureAt', DateTimeType::class, [
                'widget' => 'single_text',
                'label' => 'form.departure',
                'view_timezone' => 'Africa/Casablanca',
                'model_timezone' => 'UTC',
            ])
            ->add('arrivalAt', DateTimeType::class, [
                'widget' => 'single_text',
                'label' => 'form.arrival',
                'view_timezone' => 'Africa/Casablanca',
                'model_timezone' => 'UTC',
            ])
            ->add('seatsOffered', IntegerType::class, [
                'label' => 'form.seats_offered',
                'attr' => ['min' => 1],
            ])
            ->add('pricePerSeat', TextType::class, [
                'label' => 'form.price_per_seat',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => TripPublishData::class,
        ]);
        $resolver->setRequired('driver');
        $resolver->setAllowedTypes('driver', User::class);
    }
}
