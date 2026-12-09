<?php

namespace App\Entity;

use App\Repository\PlanteUtilisateurRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: PlanteUtilisateurRepository::class)]
class PlanteUtilisateur
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'planteUtilisateurs')]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $utilisateur = null;

    #[ORM\ManyToOne(inversedBy: 'planteUtilisateurs')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Plante $plante = null;

    #[ORM\Column(length: 255)]
    private ?string $surnom = null;

    #[ORM\Column(length: 255)]
    private ?string $photo_personnelle = null;

    #[ORM\Column]
    private ?\DateTime $date_ajout = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTime $desactive_le = null;

    /**
     * @var Collection<int, Publication>
     */
    #[ORM\OneToMany(targetEntity: Publication::class, mappedBy: 'plante_utilisateur')]
    private Collection $publications;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $notes_personnelles = null;

    #[ORM\Column(nullable: true)]
    private ?int $frequenceArrosage = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $exposition = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dateDernierArrosage = null;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $uniteArrosage = null;

    public function __construct()
    {
        $this->publications = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUtilisateur(): ?User
    {
        return $this->utilisateur;
    }

    public function setUtilisateur(?User $utilisateur): static
    {
        $this->utilisateur = $utilisateur;

        return $this;
    }

    public function getPlante(): ?Plante
    {
        return $this->plante;
    }

    public function setPlante(?Plante $plante): static
    {
        $this->plante = $plante;

        return $this;
    }

    public function getSurnom(): ?string
    {
        return $this->surnom;
    }

    public function setSurnom(string $surnom): static
    {
        $this->surnom = $surnom;

        return $this;
    }

    public function getPhotoPersonnelle(): ?string
    {
        return $this->photo_personnelle;
    }

    public function setPhotoPersonnelle(string $photo_personnelle): static
    {
        $this->photo_personnelle = $photo_personnelle;

        return $this;
    }

    public function getDateAjout(): ?\DateTime
    {
        return $this->date_ajout;
    }

    public function setDateAjout(\DateTime $date_ajout): static
    {
        $this->date_ajout = $date_ajout;

        return $this;
    }

    public function getDesactiveLe(): ?\DateTime
    {
        return $this->desactive_le;
    }

    public function setDesactiveLe(?\DateTime $desactive_le): static
    {
        $this->desactive_le = $desactive_le;

        return $this;
    }

    /**
     * @return Collection<int, Publication>
     */
    public function getPublications(): Collection
    {
        return $this->publications;
    }

    public function addPublication(Publication $publication): static
    {
        if (!$this->publications->contains($publication)) {
            $this->publications->add($publication);
            $publication->setPlanteUtilisateur($this);
        }

        return $this;
    }

    public function removePublication(Publication $publication): static
    {
        if ($this->publications->removeElement($publication)) {
            // set the owning side to null (unless already changed)
            if ($publication->getPlanteUtilisateur() === $this) {
                $publication->setPlanteUtilisateur(null);
            }
        }

        return $this;
    }

    public function getNotesPersonnelles(): ?string
    {
        return $this->notes_personnelles;
    }

    public function setNotesPersonnelles(?string $notes_personnelles): static
    {
        $this->notes_personnelles = $notes_personnelles;

        return $this;
    }

    public function getFrequenceArrosage(): ?int
    {
        return $this->frequenceArrosage;
    }

    public function setFrequenceArrosage(?int $frequenceArrosage): static
    {
        $this->frequenceArrosage = $frequenceArrosage;

        return $this;
    }

    public function getExposition(): ?string
    {
        return $this->exposition;
    }

    public function setExposition(?string $exposition): static
    {
        $this->exposition = $exposition;

        return $this;
    }

    public function getDateDernierArrosage(): ?\DateTimeImmutable
    {
        return $this->dateDernierArrosage;
    }

    public function setDateDernierArrosage(?\DateTimeImmutable $dateDernierArrosage): static
    {
        $this->dateDernierArrosage = $dateDernierArrosage;

        return $this;
    }

    public function getUniteArrosage(): ?string
    {
        return $this->uniteArrosage;
    }

    public function setUniteArrosage(?string $uniteArrosage): static
    {
        $this->uniteArrosage = $uniteArrosage;

        return $this;
    }
}
