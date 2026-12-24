<?php

declare(strict_types=1);

namespace App\State;

use ApiPlatform\Validator\Exception\ValidationException;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Refuse la modification de champs figés, en comparant l'objet dénormalisé à
 * la copie qu'API Platform en a prise avant (`$context['previous_data']`).
 *
 * Un groupe d'écriture ne peut figer un champ que pour une opération entière,
 * et il l'ignore sans rien dire. Ici, le verrou peut dépendre de l'état de
 * l'objet, et le client reçoit une 422 qui explique le refus.
 */
final class LockedFields
{
    public function __construct(
        // Lit la propriété par son getter, quel que soit son préfixe (get, is,
        // has) : pas de nom de méthode reconstruit à la main.
        private readonly PropertyAccessorInterface $propertyAccessor,
    ) {
    }

    /**
     * @param array<string, string> $messages propriété => message d'erreur
     *
     * @throws ValidationException une violation par champ modifié
     */
    public function assertUnchanged(object $previous, object $current, array $messages): void
    {
        $violations = new ConstraintViolationList();

        foreach ($messages as $field => $message) {
            $before = $this->propertyAccessor->getValue($previous, $field);
            $after = $this->propertyAccessor->getValue($current, $field);

            if (self::differ($before, $after)) {
                $violations->add(new ConstraintViolation($message, null, [], $current, $field, $after));
            }
        }

        // Une ValidationException et non une simple 422 : la réponse porte des
        // `violations`, que le front place sous le champ concerné.
        if (\count($violations) > 0) {
            throw new ValidationException($violations);
        }
    }

    private static function differ(mixed $before, mixed $after): bool
    {
        // Dates : `!=` compare la valeur. `!==` comparerait l'instance, et une
        // date renvoyée telle quelle est dénormalisée en un nouvel objet.
        if ($before instanceof \DateTimeInterface && $after instanceof \DateTimeInterface) {
            return $before != $after;
        }

        // Entités : `!==` suffit, l'identity map de Doctrine renvoie la même
        // instance pour une même ligne, que le client ait renvoyé l'IRI ou non.
        return $before !== $after;
    }
}
