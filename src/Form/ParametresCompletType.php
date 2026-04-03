<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\ParametresUtilisateur;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ParametresCompletType extends AbstractType {
    public function buildForm(FormBuilderInterface $builder, array $options): void {
        $builder

            // SECTION NOTIFICATIONS
            ->add('notifMessages', CheckboxType::class, [
                'label' => 'Notifications pour les nouveaux messages',
                'required' => false,
            ])
            ->add('notifMatchs', CheckboxType::class, [
                'label' => 'Notifications pour les nouveaux matchs',
                'required' => false,
            ])
            ->add('notifProfilsRecommandes', CheckboxType::class, [
                'label' => 'Notifications pour les nouveaux profils recommandés',
                'required' => false,
            ])
            ->add('notifEmail', CheckboxType::class, [
                'label' => 'Recevoir aussi ces notifications par email',
                'required' => false,
            ])

            // SECTION VISIBILITÉ
            ->add('visibiliteProfil', ChoiceType::class, [
                'label' => 'Visibilité de mon profil',
                'choices' => [
                    'Visible par tout le monde' => ParametresUtilisateur::VISIBILITE_TOUT_LE_MONDE,
                    'Invisible (personne ne peut me voir)' => ParametresUtilisateur::VISIBILITE_INVISIBLE,
                ],
                'required' => true,
                'attr' => [
                    'class' => 'w-full p-3 border-2 border-black font-mono text-sm',
                    'id' => 'visibility-toggle'
                ],
                'help' => 'Choisissez qui peut voir votre profil',
            ])
            ->add('visibiliteGenre', ChoiceType::class, [
                'label' => 'Mon profil est visible uniquement pour',
                'choices' => [
                    'Tout le monde' => null,
                    'Hommes uniquement' => 'HOMME',
                    'Femmes uniquement' => 'FEMME',
                    'Non binaires uniquement' => 'NONBINAIRE',
                    'Autres uniquement'       => 'AUTRE',
                ],
                'required' => false,
                'placeholder' => false,
            ])
            ->add('visibiliteAgeMin', IntegerType::class, [
                'label' => 'Âge minimum des personnes qui peuvent me voir',
                'required' => false,
                'attr' => [
                    'min' => 18,
                    'max' => 100,
                    'placeholder' => 'Aucune limite',
                ],
            ])
            ->add('visibiliteAgeMax', IntegerType::class, [
                'label' => 'Âge maximum des personnes qui peuvent me voir',
                'required' => false,
                'attr' => [
                    'min' => 18,
                    'max' => 100,
                    'placeholder' => 'Aucune limite',
                ],
            ])
            ->add('visibiliteDistanceMax', IntegerType::class, [
                'label' => 'Mon profil est visible uniquement pour les personnes dans un rayon de (km)',
                'required' => false,
                'attr' => [
                    'min' => 1,
                    'max' => 500,
                    'placeholder' => 'Infini',
                ],
                'empty_data' => null,
                'help' => 'Laissez vide pour une portée illimitée',
            ])


            // SECTION FILTRES DE DECOUVERTE

            ->add('filtreGenre', ChoiceType::class, [
                'label' => 'Je veux voir',
                'choices' => [
                    'Tout le monde' => null,
                    'Hommes'        => 'HOMME',
                    'Femmes'        => 'FEMME',
                    'Non binaires'  => 'NONBINAIRE',
                    'Autres'        => 'AUTRE',
                ],
                'required' => false,
                'placeholder' => false,
            ])
            ->add('filtreAgeMin', IntegerType::class, [
                'label' => 'Âge minimum recherché',
                'required' => false,
                'attr' => [
                    'min' => 18,
                    'max' => 100,
                    'placeholder' => '18',
                ],
            ])
            ->add('filtreAgeMax', IntegerType::class, [
                'label' => 'Âge maximum recherché',
                'required' => false,
                'attr' => [
                    'min' => 18,
                    'max' => 100,
                    'placeholder' => '100',
                ],
            ])
            ->add('filtreProximite', IntegerType::class, [
                'label' => 'Distance maximale (km)',
                'required' => false,
                'attr' => [
                    'min' => 1,
                    'max' => 500,
                    'placeholder' => 'Infini',
                ],
                'empty_data' => null,
                'help' => 'Laissez vide pour une portée illimitée',
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void {
        $resolver->setDefaults([
            'data_class' => ParametresUtilisateur::class,
        ]);
    }
}
