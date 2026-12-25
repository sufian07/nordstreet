<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\StaffMember;
use App\Staff\WeekInput;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** @extends AbstractType<WeekInput> */
final class WeekType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $lengths = StaffMember::SLOT_LENGTHS;
        $builder
            ->add('slotMinutes', ChoiceType::class, [
                'label' => 'Appointment length',
                'choices' => array_combine(array_map(static fn (int $m) => "$m minutes", $lengths), $lengths),
            ])
            ->add('days', CollectionType::class, ['entry_type' => DayType::class, 'label' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => WeekInput::class]);
    }
}
