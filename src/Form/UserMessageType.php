<?php

namespace App\Form;

use App\Entity\User;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/** Nouveau message, ou simple réponse (contenu seul) avec l'option « reply ». */
class UserMessageType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if (!$options['reply']) {
            $builder
                ->add('recipient', EntityType::class, [
                    'class' => User::class,
                    'choice_label' => 'username',
                    'choice_translation_domain' => false,
                    'constraints' => [new NotBlank()],
                    'label' => 'Recipient',
                    'placeholder' => '',
                ])
                ->add('subject', TextType::class, [
                    'constraints' => [new NotBlank(message: 'Please enter a subject'), new Length(max: 255)],
                    'label' => 'Subject',
                ])
                ->add('noReply', CheckboxType::class, [
                    'label' => 'Do not allow replies',
                    'required' => false,
                ]);
        }
        $builder->add('content', TextareaType::class, [
            'constraints' => [new NotBlank(message: 'Please enter a message'), new Length(max: 10000)],
            'label' => $options['reply'] ? 'Your reply' : 'Message',
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['reply' => false]);
        $resolver->setAllowedTypes('reply', 'bool');
    }
}
