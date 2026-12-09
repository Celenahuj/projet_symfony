<?php

namespace App\Controller\Admin;

use App\Entity\PlanteUtilisateur;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
class PlanteUtilisateurCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return PlanteUtilisateur::class;
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield AssociationField::new('utilisateur', 'Utilisateur')
            ->formatValue(static function (mixed $value, PlanteUtilisateur $planteUtilisateur): ?string {
                return null === $value ? null : $planteUtilisateur->getUtilisateur()?->getEmail();
            })
            ->hideOnForm();
        yield AssociationField::new('plante', 'Espèce')
            ->formatValue(static function (mixed $value, PlanteUtilisateur $planteUtilisateur): ?string {
                return null === $value ? null : $planteUtilisateur->getPlante()?->getNom();
            })
            ->hideOnForm();
        yield TextField::new('surnom', 'Surnom');
        yield DateTimeField::new('date_ajout', 'Ajoutée le')->hideOnForm();

        if (Crud::PAGE_INDEX === $pageName) {
            yield DateTimeField::new('desactive_le', 'Modération')
                ->setTemplatePath('admin/plante_utilisateur/moderation.html.twig');
        } elseif (Crud::PAGE_DETAIL === $pageName) {
            yield DateTimeField::new('desactive_le', 'Bloquée le');
        }
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE);
    }

    #[Route('/admin/plante-utilisateur/{id}/moderation', name: 'admin_plante_utilisateur_moderate', methods: ['POST'])]
    public function moderate(
        PlanteUtilisateur $planteUtilisateur,
        Request $request,
        EntityManagerInterface $entityManager,
    ): RedirectResponse {
        if (!$this->isCsrfTokenValid(
            'moderate_plante_utilisateur_' . $planteUtilisateur->getId(),
            $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException();
        }

        $dateBlocage = $planteUtilisateur->getDesactiveLe();
        if (null === $dateBlocage) {
            $dateBlocage = new \DateTime();
            $planteUtilisateur->setDesactiveLe($dateBlocage);
            foreach ($planteUtilisateur->getPublications() as $publication) {
                if (null === $publication->getDesactiveLe()) {
                    $publication->setDesactiveLe(clone $dateBlocage);
                }
            }
            $this->addFlash('success', 'La plante et ses publications ont été bloquées.');
        } else {
            $planteUtilisateur->setDesactiveLe(null);
            foreach ($planteUtilisateur->getPublications() as $publication) {
                $datePublicationBloquee = $publication->getDesactiveLe();
                if (null !== $datePublicationBloquee
                    && $datePublicationBloquee->format('Y-m-d H:i:s') === $dateBlocage->format('Y-m-d H:i:s')) {
                    $publication->setDesactiveLe(null);
                }
            }
            $this->addFlash('success', 'La plante et ses publications ont été réactivées.');
        }

        $entityManager->flush();

        return $this->redirectToRoute('admin_plante_utilisateur_index');
    }
}
