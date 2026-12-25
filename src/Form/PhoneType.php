<?php

namespace App\Form;

use App\Service\PhoneNumber;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;

class PhoneType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addModelTransformer(new CallbackTransformer(
            static fn (?string $phone) => $phone,
            static fn (?string $input) => null === $input
                ? null
                : PhoneNumber::normalize($input) ?? throw new TransformationFailedException('Invalid phone number.'),
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'label' => 'Номер телефона',
            'invalid_message' => 'Проверьте номер телефона. Пример: +7 999 123-45-67.',
            'constraints' => [new NotBlank(message: 'Укажите номер телефона.')],
            'attr' => ['autocomplete' => 'tel', 'placeholder' => '+7 999 123-45-67'],
        ]);
    }

    public function getParent(): string
    {
        return TelType::class;
    }
}
