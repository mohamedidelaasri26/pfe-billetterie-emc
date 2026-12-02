<?php

namespace App\Form;

use App\Entity\ConfigurationSalle;
use App\Entity\Evenement;
use App\Entity\Representation;
use App\Enum\StatutRepresentation;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class RepresentationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('evenement', EntityType::class, [
                'class' => Evenement::class,
                'choice_label' => 'titre',
                'label' => 'Événement',
            ])
            ->add('configurationSalle', EntityType::class, [
                'class' => ConfigurationSalle::class,
                'choice_label' => 'nom',
                'label' => 'Configuration de salle',
            ])
            ->add('dateHeure', DateTimeType::class, [
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'label' => 'Date et heure',
            ])
            ->add('statut', EnumType::class, [
                'class' => StatutRepresentation::class,
                'choice_label' => static fn (StatutRepresentation $s): string => $s->label(),
                'label' => 'Statut',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Representation::class]);
    }
}
