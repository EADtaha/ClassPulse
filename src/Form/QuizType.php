<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Quiz;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class QuizType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, [
                'label' => 'Titre du quiz',
                'attr' => ['placeholder' => 'Ex. Évaluation continue n°2'],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Consignes',
                'required' => false,
                'attr' => ['rows' => 2],
            ])
            ->add('opensAt', DateTimeType::class, [
                'label' => 'Date d\'ouverture',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ])
            ->add('closesAt', DateTimeType::class, [
                'label' => 'Date de fermeture',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ])
            ->add('durationMinutes', IntegerType::class, [
                'label' => 'Durée (minutes)',
                'attr' => ['min' => 1, 'max' => 240],
            ])
            ->add('maxAttempts', IntegerType::class, [
                'label' => 'Nombre max de tentatives',
                'attr' => ['min' => 1, 'max' => 20],
            ])
            ->add('isRemediation', CheckboxType::class, [
                'label' => 'Quiz de remédiation / entraînement',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Quiz::class]);
    }
}
