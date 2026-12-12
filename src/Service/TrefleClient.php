<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class TrefleClient
{
    private const string BASE_URL = 'https://trefle.io/api/v1/';

    public function __construct(
        private HttpClientInterface $client,
        #[Autowire(env: 'KEY')]
        private string $token,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function getSpecies(int $id): array
    {
        return $this->requestData('species/' . $id);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function searchSpecies(string $query, int $limit = 30): array
    {
        $data = $this->requestData('species/search', [
            'q' => $query,
            'limit' => $limit,
        ]);

        foreach ($data as $species) {
            if (!\is_array($species)) {
                throw new HttpException(502, 'Le service de plantes a renvoyé une réponse invalide.');
            }
        }

        return array_values($data);
    }

    /**
     * @param array<string, int|string> $query
     *
     * @return array<string, mixed>
     */
    private function requestData(string $path, array $query = []): array
    {
        try {
            $response = $this->client->request('GET', self::BASE_URL . $path, [
                'query' => array_merge($query, ['token' => $this->token]),
            ]);
            $statusCode = $response->getStatusCode();
            if (Response::HTTP_NOT_FOUND === $statusCode) {
                throw new NotFoundHttpException('Plante introuvable sur Trefle.');
            }
            if (Response::HTTP_OK !== $statusCode) {
                throw new HttpException(502, 'Le service de plantes est indisponible.');
            }

            $payload = $response->toArray(false);
        } catch (DecodingExceptionInterface $exception) {
            throw new HttpException(502, 'Le service de plantes a renvoyé une réponse invalide.', $exception);
        } catch (TransportExceptionInterface $exception) {
            throw new HttpException(502, 'Le service de plantes est indisponible.', $exception);
        }

        $data = $payload['data'] ?? null;
        if (!\is_array($data)) {
            throw new HttpException(502, 'Le service de plantes a renvoyé une réponse invalide.');
        }

        return $data;
    }
}
