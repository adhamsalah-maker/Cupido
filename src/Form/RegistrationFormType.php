<?php

namespace App\Form;

use App\Entity\Utilisateur;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\LessThan;
use Symfony\Component\Validator\Constraints\Regex;

class RegistrationFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('prenom', TextType::class, [
                'label' => 'Prénom',
                'required' => true,
                'constraints' => [
                    new NotBlank(
                        message: 'Le prénom ne peut pas être vide.'
                    ),
                    new Regex(
                        pattern: '/^[^0-9]*$/',
                        message: 'Le prénom ne peut pas contenir de chiffres.'
                    )
                ]
            ])
            ->add('email', null, [
                'label' => 'Email',
            ])
            ->add('dateNaissance', DateType::class, [
                'label' => 'Date de naissance',
                'widget' => 'single_text',
                'constraints' => [
                    new NotBlank(),
                    new LessThan(value: '-18 years', message: 'Vous devez avoir au moins 18 ans.'),
                ],
            ])
            ->add('ville', TextType::class, [
                'label' => 'Ville',
                'required' => true,
                'attr' => [
                    'placeholder' => 'Localisez-vous ou tapez votre ville...',
                    'class' => 'w-full border-2 border-black p-2 font-mono focus:outline-none focus:ring-2 focus:ring-black bg-white',
                    'autocomplete' => 'off',
                ],
                'constraints' => [
                    new NotBlank(message: 'La ville est obligatoire.'),
                ],
            ])
            ->add('latitude', NumberType::class, [
                'required' => true,
                'mapped' => false,
                'label' => false,
                'attr' => ['class' => 'hidden'],
            ])
            ->add('longitude', NumberType::class, [
                'required' => true,
                'mapped' => false,
                'label' => false,
                'attr' => ['class' => 'hidden'],
            ])
            ->add('genre', ChoiceType::class, [
                'label' => 'Genre',
                'required' => true,
                'placeholder' => 'Choisir…',
                'choices' => [
                    'Homme' => 'HOMME',
                    'Femme' => 'FEMME',
                    'Non binaire' => 'NONBINAIRE',
                    'Autre' => 'AUTRE',
                ],
                'constraints' => [
                    new NotBlank(message: 'Veuillez sélectionner un genre.'),
                ],
            ])
            ->add('plainPassword', RepeatedType::class, [
                'mapped' => false,
                'type' => PasswordType::class,
                'first_options'  => [
                    'label' => 'Mot de passe',
                    'attr' => ['autocomplete' => 'new-password'],
                ],
                'second_options' => [
                    'label' => 'Confirmer le mot de passe',
                    'attr' => ['autocomplete' => 'new-password'],
                ],
                'invalid_message' => 'Les deux mots de passe doivent être identiques.',
                'constraints' => [
                    new NotBlank(message: 'Veuillez saisir un mot de passe'),
                    new Length(
                        min: 8,
                        max: 4096,
                        minMessage: 'Le mot de passe doit faire au moins {{ limit }} caractères'
                    ),
                ],
            ])
            ->add('centresInteret', \Symfony\Bridge\Doctrine\Form\Type\EntityType::class, [
                'mapped' => false,
                'class' => \App\Entity\CentreInteret::class,
                'choice_label' => 'nom',
                'multiple' => true,
                'expanded' => true,
                'label' => 'Centres d\'intérêt (1 minimum)',
                'constraints' => [
                    new \Symfony\Component\Validator\Constraints\Count(
                        min: 1,
                        minMessage: 'Vous devez sélectionner au moins un centre d\'intérêt.'
                    ),
                ],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Utilisateur::class,
        ]);
    }
}
