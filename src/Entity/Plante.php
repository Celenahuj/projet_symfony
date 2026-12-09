<?php

namespace App\Entity;

use App\Repository\PlanteRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: PlanteRepository::class)]
class Plante
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private ?string $nom = null;

    #[ORM\Column(length: 255)]
    private ?string $espece = null;

   #[ORM\Column(type: 'text')]
   private ?string $description = null;

    #[ORM\Column(length: 255)]
    private ?string $besoins_arrosage = null;

    #[ORM\Column(length: 255)]
    private ?string $besoins_lumiere = null;

    #[ORM\Column(length: 255)]
    private ?string $url_image = null;

    #[ORM\Column(nullable: true)]
    private ?int $idAPI = null;

    /**
     * @var Collection<int, Favori>
     */
    #[ORM\OneToMany(targetEntity: Favori::class, mappedBy: 'plante')]
    private Collection $favoris;

    /**
     * @var Collection<int, PlanteUtilisateur>
     */
    #[ORM\OneToMany(targetEntity: PlanteUtilisateur::class, mappedBy: 'plante')]
    private Collection $planteUtilisateurs;

    public function __construct()
    {
        $this->favoris = new ArrayCollection();
        $this->planteUtilisateurs = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = $nom;

        return $this;
    }

    public function getEspece(): ?string
    {
        return $this->espece;
    }

    public function setEspece(string $espece): static
    {
        $this->espece = $espece;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getBesoinsArrosage(): ?string
    {
        return $this->besoins_arrosage;
    }

    public function setBesoinsArrosage(string $besoins_arrosage): static
    {
        $this->besoins_arrosage = $besoins_arrosage;

        return $this;
    }

    public function getBesoinsLumiere(): ?string
    {
        return $this->besoins_lumiere;
    }

    public function setBesoinsLumiere(string $besoins_lumiere): static
    {
        $this->besoins_lumiere = $besoins_lumiere;

        return $this;
    }

    public function getUrlImage(): ?string
    {
        return $this->url_image;
    }

    public function setUrlImage(string $url_image): static
    {
        $this->url_image = $url_image;

        return $this;
    }

    public function getIdAPI(): ?int
    {
        return $this->idAPI;
    }

    public function setIdAPI(?int $idAPI): static
    {
        $this->idAPI = $idAPI;

        return $this;
    }

    /**
     * @return Collection<int, Favori>
     */
    public function getFavoris(): Collection
    {
        return $this->favoris;
    }

    public function addFavori(Favori $favori): static
    {
        if (!$this->favoris->contains($favori)) {
            $this->favoris->add($favori);
            $favori->setPlante($this);
        }

        return $this;
    }

    public function removeFavori(Favori $favori): static
    {
        if ($this->favoris->removeElement($favori)) {
            // set the owning side to null (unless already changed)
            if ($favori->getPlante() === $this) {
                $favori->setPlante(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, PlanteUtilisateur>
     */
    public function getPlanteUtilisateurs(): Collection
    {
        return $this->planteUtilisateurs;
    }

    public function addPlanteUtilisateur(PlanteUtilisateur $planteUtilisateur): static
    {
        if (!$this->planteUtilisateurs->contains($planteUtilisateur)) {
            $this->planteUtilisateurs->add($planteUtilisateur);
        }

        if ($planteUtilisateur->getPlante() !== $this) {
            $planteUtilisateur->setPlante($this);
        }

        return $this;
    }
}
