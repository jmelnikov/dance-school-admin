<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Имя, фамилия и телефон. С опцией with_business — ещё и название бизнеса.
 */
class PersonType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('firstName', TextType::class, [
                'label' => 'Имя',
                'attr' => ['autocomplete' => 'given-name'],
                'constraints' => [new NotBlank(message: 'Укажите имя.'), new Length(max: 100, maxMessage: 'Не больше {{ limit }} символов.')],
            ])
            ->add('lastName', TextType::class, [
                'label' => 'Фамилия',
                'attr' => ['autocomplete' => 'family-name'],
                'constraints' => [new NotBlank(message: 'Укажите фамилию.'), new Length(max: 100, maxMessage: 'Не больше {{ limit }} символов.')],
            ])
            ->add('phone', PhoneType::class);

        if ($options['with_business']) {
            $builder->add('businessName', TextType::class, [
                'label' => 'Название бизнеса (необязательно)',
                'required' => false,
                'attr' => ['autocomplete' => 'organization'],
                'constraints' => [new Length(max: 150, maxMessage: 'Не больше {{ limit }} символов.')],
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefault('with_business', false)->setAllowedTypes('with_business', 'bool');
    }
}
