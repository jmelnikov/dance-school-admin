<?php

namespace App\Form;

use App\Entity\Schedule;
use App\Enum\ScheduleFormat;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\Range;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

class ScheduleType extends AbstractType
{
    public const DAYS = [
        1 => 'Понедельник',
        2 => 'Вторник',
        3 => 'Среда',
        4 => 'Четверг',
        5 => 'Пятница',
        6 => 'Суббота',
        7 => 'Воскресенье',
    ];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        foreach (self::DAYS as $day => $name) {
            $builder
                ->add("day$day", CheckboxType::class, ['label' => $name, 'required' => false])
                ->add("from$day", ChoiceType::class, ['label' => "$name, начало", 'choices' => self::hours(0, 23)])
                ->add("to$day", ChoiceType::class, ['label' => "$name, конец", 'choices' => self::hours(1, 24)]);
        }

        $builder
            ->add('format', EnumType::class, [
                'label' => 'Формат записи',
                'class' => ScheduleFormat::class,
                'choice_label' => static fn (ScheduleFormat $format) => $format->label(),
                'expanded' => true,
                'constraints' => [new NotNull(message: 'Выберите формат.')],
            ])
            ->add('capacity', IntegerType::class, [
                'label' => 'Максимум участников в группе',
                'required' => false,
                'invalid_message' => 'Введите целое число.',
                'attr' => ['min' => 1, 'max' => 1000],
                'constraints' => [new Range(min: 1, max: 1000, notInRangeMessage: 'Введите число от {{ min }} до {{ max }}.')],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefault('constraints', [new Callback(self::validate(...))]);
    }

    public static function toFormData(Schedule $schedule): array
    {
        $isNew = null === $schedule->getSlug();
        $data = [
            'format' => $schedule->getFormat(),
            'capacity' => $schedule->isGroup() ? $schedule->getCapacity() : 10,
        ];

        foreach (self::DAYS as $day => $name) {
            $hours = $schedule->getWorkingHours()[$day] ?? null;
            $data["day$day"] = null !== $hours || ($isNew && $day <= 5);
            [$data["from$day"], $data["to$day"]] = $hours ?? [10, 19];
        }

        return $data;
    }

    /**
     * @return array<int, array{int, int}>
     */
    public static function workingHours(array $data): array
    {
        $hours = [];
        foreach (self::DAYS as $day => $name) {
            if ($data["day$day"]) {
                $hours[$day] = [$data["from$day"], $data["to$day"]];
            }
        }

        return $hours;
    }

    private static function validate(array $data, ExecutionContextInterface $context): void
    {
        $anyDay = false;
        foreach (self::DAYS as $day => $name) {
            if (!$data["day$day"]) {
                continue;
            }
            $anyDay = true;
            if ($data["from$day"] >= $data["to$day"]) {
                $context->addViolation("$name: конец рабочего дня должен быть позже начала.");
            }
        }

        if (!$anyDay) {
            $context->addViolation('Выберите хотя бы один рабочий день.');
        }
        if (ScheduleFormat::Group === $data['format'] && null === $data['capacity']) {
            $context->addViolation('Укажите максимум участников в группе.');
        }
    }

    private static function hours(int $from, int $to): array
    {
        $choices = [];
        foreach (range($from, $to) as $hour) {
            $choices[sprintf('%02d:00', $hour)] = $hour;
        }

        return $choices;
    }
}
