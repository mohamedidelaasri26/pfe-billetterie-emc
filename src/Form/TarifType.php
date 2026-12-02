<?php

namespace App\Form;

use App\Entity\Tarif;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class TarifType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('code', TextType::class, ['label' => 'Code unique (ex: PLEIN)'])
            ->add('libelle', TextType::class, ['label' => 'Libellé'])
            ->add('description', TextType::class, [
                'label' => 'Description',
                'required' => false,
            ])
            ->add('quantiteMin', IntegerType::class, ['label' => 'Quantité minimale par commande'])
            ->add('rolesAutorises', ChoiceType::class, [
                'label' => 'Rôles autorisés à appliquer ce tarif',
                'multiple' => true,
                'expanded' => true,
                'choices' => [
                    'Client en ligne (ROLE_CLIENT)' => 'ROLE_CLIENT',
                    'Guichetier (ROLE_GUICHETIER)' => 'ROLE_GUICHETIER',
                    'Administrateur (ROLE_ADMIN)' => 'ROLE_ADMIN',
                ],
            ])
            ->add('actif', CheckboxType::class, [
                'label' => 'Tarif actif',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Tarif::class]);
    }
}
