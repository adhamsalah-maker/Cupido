<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\ParametresUtilisateur;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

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
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ParametresUtilisateur::class,
        ]);
    }
}
