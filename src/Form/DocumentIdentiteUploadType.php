<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\NotBlank;

class DocumentIdentiteUploadType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('typeDocument', ChoiceType::class, [
                'label' => 'Type de document',
                'choices' => [
                    'Carte d\'identité' => 'CNI',
                    'Passeport' => 'PASSEPORT',
                    'Permis de conduire' => 'PERMIS',
                ],
                'required' => true,
                'empty_data' => null,
                'placeholder' => 'Sélectionnez un type...',
                'constraints' => [
                    new NotBlank(message: 'Veuillez sélectionner un type de document.'),
                ],
            ])
            ->add('fichier', FileType::class, [
                'label' => 'Document (JPG/PNG/PDF)',
                'mapped' => false,
                'constraints' => [
                    new NotBlank(message: 'Veuillez sélectionner un fichier.'),
                    new File(
                        maxSize: '5M',
                        mimeTypes: [
                            'image/jpeg',
                            'image/png',
                            'application/pdf',
                        ],
                        mimeTypesMessage: 'Format invalide. Formats acceptés : JPG, PNG, PDF.',
                    ),
                ],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'csrf_protection' => true,
        ]);
    }
}
