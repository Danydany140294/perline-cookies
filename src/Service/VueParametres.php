<?php

namespace App\Service;

/**
 * Vue en lecture seule d'un groupe de paramètres pour Twig (`boutique.nom_marque`, `livraison.seuil_gratuite_centimes`...).
 * Les valeurs sont lues À LA DEMANDE (défaut des fichiers de configuration + surcharges de l'écran « Paramètres de la boutique »).
 *
 * « Aperçu boutique réelle » (administrateur principal seulement) : `boutique.mode_demo` vaut faux dans les gabarits, pour
 * lui seul. Seul l'affichage change : le PHP (paiement, non-indexation, garde de la démo...) lit IdentiteBoutique::modeDemo().
 *
 * @implements \ArrayAccess<string, mixed>
 */
class VueParametres implements \ArrayAccess
{
    public function __construct(private ParametresBoutique $parametres, private string $groupe, private ?ApercuBoutiqueReelle $apercu = null)
    {
    }

    /** @return array<string, mixed> */
    private function valeurs(): array
    {
        $valeurs = match ($this->groupe) {
            'livraison' => $this->parametres->livraison(),
            'retrait' => $this->parametres->retrait(),
            default => $this->parametres->boutique(),
        };
        if ('boutique' === $this->groupe && ($valeurs['mode_demo'] ?? false) && null !== $this->apercu && $this->apercu->actif()) {
            $valeurs['mode_demo'] = false;
        }

        return $valeurs;
    }

    public function offsetExists(mixed $offset): bool
    {
        return array_key_exists($offset, $this->valeurs());
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->valeurs()[$offset] ?? null;
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new \LogicException('Les paramètres se modifient dans l\'administration.');
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new \LogicException('Les paramètres se modifient dans l\'administration.');
    }
}
