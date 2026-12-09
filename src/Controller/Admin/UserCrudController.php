<?php

namespace App\Controller\Admin;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\ArrayField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

class UserCrudController extends AbstractCrudController
{
    public function __construct(private readonly UserPasswordHasherInterface $passwordHasher)
    {
    }

    public static function getEntityFqcn(): string
    {
        return User::class;
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield EmailField::new('email');
        yield TextField::new('username');

        if (Crud::PAGE_INDEX === $pageName || Crud::PAGE_DETAIL === $pageName) {
            yield ArrayField::new('roles');
        } else {
            yield ChoiceField::new('roles')
                ->setChoices([
                    'Utilisateur' => 'ROLE_USER',
                    'Administrateur' => 'ROLE_ADMIN',
                ])
                ->allowMultipleChoices()
                ->renderExpanded();

            $passwordConstraints = [
                new Length(
                    min: 12,
                    minMessage: 'Le mot de passe doit contenir au moins {{ limit }} caractères.',
                    max: 4096,
                ),
            ];
            if (Crud::PAGE_NEW === $pageName) {
                array_unshift($passwordConstraints, new NotBlank(message: 'Veuillez saisir un mot de passe.'));
            }

            yield TextField::new('plainPassword', 'Mot de passe')
                ->onlyOnForms()
                ->setFormType(PasswordType::class)
                ->setFormTypeOption('mapped', false)
                ->setFormTypeOption('attr', ['autocomplete' => 'new-password'])
                ->setFormTypeOption('constraints', $passwordConstraints)
                ->setRequired(Crud::PAGE_NEW === $pageName);
        }
    }

    public function persistEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        if (!$entityInstance instanceof User) {
            throw new \LogicException('The user CRUD can only persist User entities.');
        }

        $this->hashSubmittedPassword($entityInstance, required: true);
        $entityInstance->setCreatedAt(new \DateTimeImmutable());

        parent::persistEntity($entityManager, $entityInstance);
    }

    public function updateEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        if (!$entityInstance instanceof User) {
            throw new \LogicException('The user CRUD can only update User entities.');
        }

        $this->hashSubmittedPassword($entityInstance, required: false);

        parent::updateEntity($entityManager, $entityInstance);
    }

    private function hashSubmittedPassword(User $user, bool $required): void
    {
        $context = $this->getContext();
        if (null === $context) {
            throw new \LogicException('The password can only be processed inside an EasyAdmin request.');
        }

        $formData = $context->getRequest()->request->all($context->getEntity()->getName());
        $plainPassword = $formData['plainPassword'] ?? null;

        if (null === $plainPassword || '' === $plainPassword) {
            if ($required) {
                throw new \LogicException('A password is required when creating a user.');
            }

            return;
        }

        if (!\is_string($plainPassword)) {
            throw new \LogicException('The submitted password must be a string.');
        }

        $user->setPassword($this->passwordHasher->hashPassword($user, $plainPassword));
    }
}
