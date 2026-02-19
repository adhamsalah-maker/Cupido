<?php

namespace App\Form;

use App\Entity\ParametresUtilisateur;
use App\Entity\Utilisateur;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\All;

class ProfileFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('prenom', TextType::class, [
                'label' => 'Prénom',
                'required' => true,
                'attr' => [
                    'class' => 'form-control',
                ],
            ])
            ->add('ville', TextType::class, [
                            'label' => 'Ville',
                            'required' => true,
                            'attr' => ['class' => 'form-control']
                        ])
            ->add('latitude', HiddenType::class, [
                'mapped' => false,
                'required' => false,
            ])
            ->add('longitude', HiddenType::class, [
                'mapped' => false,
                'required' => false,
            ])
            ->add('description', TextareaType::class, [
                            'label' => 'Description',
                            'required' => false,
                            'attr' => ['rows' => 5, 'class' => 'form-control']
                        ])
            ->add('profilePhoto', FileType::class, [
                'label' => 'Photo de profil',
                'mapped' => false,
                'required' => false,
                'attr' => ['class' => 'form-control', 'accept' => 'image/*'],
                'constraints' => [
                    new File(
                        maxSize: '5M',
                        mimeTypes: ['image/jpeg', 'image/png', 'image/jpg'],
                        mimeTypesMessage: 'Veuillez uploader une image valide (JPG, JPEG, PNG)'
                    )
                ],
            ])
            ->add('newPhotos', FileType::class, [
                'label' => 'Ajouter des photos (JPG, PNG, max 5Mo)',
                'multiple' => true,
                'mapped' => false,
                'required' => false,
                'attr' => ['class' => 'form-control', 'accept' => 'image/*'],
                'constraints' => [
                    new All([
                        new File(
                            maxSize: '5M',
                            mimeTypes: ['image/jpeg', 'image/png', 'image/jpg'],
                            mimeTypesMessage: 'Veuillez uploader une image valide (JPG, JPEG, PNG)'
                        )
                    ])
                ],
            ])
            ->add('save', SubmitType::class, [
                'label' => 'Enregistrer les modifications',
                'attr' => ['class' => 'btn btn-primary mt-3']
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
