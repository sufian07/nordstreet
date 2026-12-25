<?php

declare(strict_types=1);

namespace App\Form;

use App\Staff\DayInput;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TimeType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** @extends AbstractType<DayInput> */
final class DayType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $time = ['widget' => 'single_text', 'input' => 'string', 'input_format' => 'H:i', 'required' => false];
        $builder
            ->add('opens', TimeType::class, $time + ['label' => 'Opens'])
            ->add('closes', TimeType::class, $time + ['label' => 'Closes']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => DayInput::class]);
    }
}
