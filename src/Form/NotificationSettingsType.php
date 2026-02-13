<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\ParametresUtilisateur;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;

class NotificationSettingsType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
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
            ->add('filtreAgeMin', IntegerType::class, [
                'label' => 'Âge minimum recherché',
                'required' => false,
            ])
            ->add('filtreAgeMax', IntegerType::class, [
                'label' => 'Âge maximum recherché',
                'required' => false,
            ])
            ->add('filtreGenre', ChoiceType::class, [
                'label' => 'Genre recherché',
                'required' => false,
                'choices' => [
                    'Homme' => 'Homme',
                    'Femme' => 'Femme',
                ],
                'placeholder' => 'Tous',
            ])
            ->add('filtreProximite', IntegerType::class, [
                'label' => 'Distance maximale (km)',
                'required' => false,
            ])
            ->add('visibiliteProfil', ChoiceType::class, [
                'label' => 'Qui peut voir mon profil ?',
                'choices' => [
                    'Tout le monde' => \App\Entity\Utilisateur::VISIBILITE_TOUT_LE_MONDE,
                    'Personne' => \App\Entity\Utilisateur::VISIBILITE_PERSONNE,
                ],
            ]);



    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ParametresUtilisateur::class,
        ]);
    }
}
