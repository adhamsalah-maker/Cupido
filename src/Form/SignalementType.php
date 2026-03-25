<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class SignalementType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('raison', ChoiceType::class, [
                'label' => 'Raison du signalement',
                'choices' => [
                    'Comportement inapproprié' => 'Comportement inapproprié',
                    'Faux profil' => 'Faux profil',
                    'Photos inappropriées' => 'Photos inappropriées',
                    'Harcèlement' => 'Harcèlement',
                    'Spam / Arnaque' => 'Spam / Arnaque',
                    'Autre' => 'Autre',
                ],
                'placeholder' => 'Choisissez une raison',
                'required' => true,
            ])
            ->add('details', TextareaType::class, [
                'label' => 'Détails complémentaires',
                'required' => false,
                'mapped' => false,
                'attr' => [
                    'rows' => 5,
                    'placeholder' => 'Ajoutez des précisions si nécessaire',
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([]);
    }
}
