<?php

namespace App\Form;

use App\Entity\Evenement;
use App\Enum\CategorieEvenement;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class EvenementType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('titre', TextType::class, ['label' => 'Titre de l\'événement'])
            ->add('categorie', EnumType::class, [
                'class' => CategorieEvenement::class,
                'choice_label' => static fn (CategorieEvenement $c): string => $c->label(),
                'label' => 'Catégorie',
            ])
            ->add('dureeMinutes', IntegerType::class, ['label' => 'Durée (minutes)'])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'attr' => ['rows' => 4],
            ])
            ->add('actif', CheckboxType::class, [
                'label' => 'Visible au public',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Evenement::class]);
    }
}
