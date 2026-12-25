<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Chapter;
use App\Entity\Competency;
use App\Entity\Course;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class CompetencyType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var Course|null $course */
        $course = $options['course'];

        $builder
            ->add('name', TextType::class, [
                'label' => 'Nom de la compétence',
                'attr' => ['placeholder' => 'Ex. Pointeurs, Boucles, SQL JOIN…'],
            ])
            ->add('chapter', EntityType::class, [
                'class' => Chapter::class,
                'choice_label' => 'title',
                'required' => false,
                'placeholder' => 'Aucun chapitre spécifique',
                'label' => 'Chapitre associé',
                'query_builder' => static fn (EntityRepository $er) => $er->createQueryBuilder('ch')
                    ->andWhere('ch.course = :course')
                    ->setParameter('course', $course)
                    ->orderBy('ch.position', 'ASC'),
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'attr' => ['rows' => 2],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Competency::class,
            'course' => null,
        ]);
    }
}
