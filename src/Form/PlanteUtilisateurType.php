<?php

namespace App\Form;

use App\Entity\PlanteUtilisateur;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Image;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\LessThanOrEqual;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\Range;

class PlanteUtilisateurType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('surnom', TextType::class, [
                'constraints' => [
                    new NotBlank(message: 'Veuillez saisir un surnom.'),
                    new Length(
                        max: 255,
                        maxMessage: 'Le surnom ne peut pas dépasser {{ limit }} caractères.',
                    ),
                ],
            ])
            ->add('photo', FileType::class, [
                'mapped' => false,
                'required' => $options['for_add'],
                'constraints' => [
                    ...($options['for_add'] ? [new NotNull(message: 'Veuillez ajouter une photo.')] : []),
                    new Image(
                        maxSize: '5M',
                        mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
                        mimeTypesMessage: 'Choisissez une image JPG, PNG ou WEBP de 5 Mo maximum.',
                    ),
                ],
            ]);

        if ($options['for_add']) {
            return;
        }

        $builder
            ->add('notesPersonnelles', TextareaType::class, [
                'required' => false,
                'empty_data' => null,
                'constraints' => [
                    new Length(
                        max: 10000,
                        maxMessage: 'Les notes ne peuvent pas dépasser {{ limit }} caractères.',
                    ),
                ],
            ])
            ->add('frequenceArrosage', IntegerType::class, [
                'required' => false,
                'empty_data' => null,
                'constraints' => [
                    new Range(
                        min: 1,
                        max: 365,
                        notInRangeMessage: 'La fréquence doit être comprise entre {{ min }} et {{ max }}.',
                    ),
                ],
            ])
            ->add('uniteArrosage', ChoiceType::class, [
                'required' => false,
                'placeholder' => 'Unité',
                'choices' => [
                    'Heure(s)' => 'heure',
                    'Jour(s)' => 'jour',
                    'Semaine(s)' => 'semaine',
                    'Mois' => 'mois',
                ],
                'empty_data' => null,
            ])
            ->add('exposition', ChoiceType::class, [
                'required' => false,
                'placeholder' => 'Non renseignée',
                'choices' => [
                    'Plein soleil' => 'Plein soleil',
                    'Lumière indirecte' => 'Lumière indirecte',
                    'Mi-ombre' => 'Mi-ombre',
                    'Ombre' => 'Ombre',
                ],
                'empty_data' => null,
            ])
            ->add('dateDernierArrosage', DateType::class, [
                'required' => false,
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'constraints' => [
                    new LessThanOrEqual('today', message: 'La date ne peut pas être dans le futur.'),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => PlanteUtilisateur::class,
            'for_add' => false,
        ]);
        $resolver->setAllowedTypes('for_add', 'bool');
    }
}
