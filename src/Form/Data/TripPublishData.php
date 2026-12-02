<?php

declare(strict_types=1);

namespace App\Form\Data;

use App\Entity\City;
use App\Entity\Vehicle;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final class TripPublishData
{
    #[Assert\NotNull(message: 'Choisissez un véhicule')]
    public ?Vehicle $vehicle = null;

    #[Assert\NotNull(message: 'Choisissez la ville de départ')]
    public ?City $departureCity = null;

    #[Assert\NotNull(message: 'Choisissez la ville d’arrivée')]
    public ?City $arrivalCity = null;

    /** @var list<City|null> */
    public array $intermediateCities = [];

    #[Assert\NotNull(message: 'Indiquez le départ')]
    public ?\DateTimeImmutable $departureAt = null;

    #[Assert\NotNull(message: 'Indiquez l’arrivée')]
    public ?\DateTimeImmutable $arrivalAt = null;

    #[Assert\Positive]
    public int $seatsOffered = 1;

    #[Assert\NotBlank]
    public string $pricePerSeat = '';

    #[Assert\Callback]
    public function validateChain(ExecutionContextInterface $context): void
    {
        $stops = array_values(array_filter(
            [$this->departureCity, ...$this->intermediateCities, $this->arrivalCity],
            static fn (?City $city): bool => $city !== null
        ));
        $ids = array_map(static fn (City $city): ?int => $city->getId(), $stops);
        if (count($ids) !== count(array_unique($ids))) {
            $context->buildViolation('Chaque arrêt doit être une ville distincte.')->addViolation();
        }
        if (count($this->intermediateCities) > 3) {
            $context->buildViolation('Trois arrêts intermédiaires au plus.')->addViolation();
        }
    }
}
