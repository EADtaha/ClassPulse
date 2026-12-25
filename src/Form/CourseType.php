<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Category;
use App\Entity\Course;
use App\Enum\CourseStatus;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class CourseType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, [
                'label' => 'Titre du cours',
                'attr' => ['placeholder' => 'Ex. Programmation C++ avancée'],
            ])
            ->add('category', EntityType::class, [
                'class' => Category::class,
                'choice_label' => 'name',
                'label' => 'Catégorie',
                'placeholder' => 'Choisir une catégorie',
            ])
            ->add('level', TextType::class, [
                'label' => 'Niveau / Filière',
                'attr' => ['placeholder' => 'Ex. 3IIR'],
            ])
            ->add('status', EnumType::class, [
                'class' => CourseStatus::class,
                'choice_label' => static fn (CourseStatus $s): string => $s->label(),
                'label' => 'Statut',
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'attr' => ['rows' => 4, 'placeholder' => 'Objectifs pédagogiques, prérequis, organisation…'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Course::class]);
    }
}
