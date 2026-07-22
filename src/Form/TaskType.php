<?php

namespace App\Form;

use App\Entity\Grid;
use App\Entity\Task;
use App\Repository\GridRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\User\UserInterface;

class TaskType extends AbstractType
{
    private Security $security;

    public function __construct(Security $security)
    {
        $this->security = $security;
    }

    private function getUser(): UserInterface
    {
        return $this->security->getUser();
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('grid_id', EntityType::class, [
                'class' => Grid::class,
                'choice_label' => 'name',
                'query_builder' => function (GridRepository $gridRepository) {
                    return $gridRepository->createQueryBuilder('g')
                        ->leftJoin('g.product_id', 'p')
                        ->leftJoin('App\Entity\OrderPosition', 'op', 'WITH', 'op.product_id = p.uuid')
                        ->where('g.user_id = :user')
                        ->andWhere('op.task_id IS NULL')
                        ->andWhere('op.user_id = :user')
                        ->setParameter('user', $this->getUser())
                        ->groupBy('g.uuid')
                        ->having('COUNT(op.uuid) > 0');
                },
                'multiple' => false,
                'expanded' => false,
                'by_reference' => true,
                'required' => true,
                'attr' => ['class' => 'grid-selector'], // Used for JavaScript
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Task::class,
        ]);
    }
}
