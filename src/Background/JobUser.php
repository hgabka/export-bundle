<?php

namespace Hgabka\ExportBundle\Background;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Hgabka\ExportBundle\Exception\ExportException;
use Symfony\Component\Security\Core\User\UserInterface;
use Throwable;

use function is_array;
use function is_string;

use const JSON_THROW_ON_ERROR;

/**
 * Keeps who asked for a job, so that the run can act in their name. A user that is an entity is loaded again when
 * the job runs (only their id is kept); any other one is kept as it was.
 */
final readonly class JobUser
{
    public function __construct(private ?ManagerRegistry $registry = null)
    {
    }

    /**
     * @throws ExportException
     */
    public function keep(UserInterface $user): string
    {
        try {
            $manager = $this->registry?->getManagerForClass($user::class);
            if ($manager instanceof EntityManagerInterface) {
                $metadata = $manager->getClassMetadata($user::class);

                return (string) json_encode(['class' => $metadata->getName(), 'id' => $metadata->getIdentifierValues($user)], JSON_THROW_ON_ERROR);
            }

            return (string) json_encode(['user' => base64_encode(serialize($user))], JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            throw new ExportException('The user of the export cannot be kept: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @throws ExportException when the user is no more
     */
    public function restore(string $owner): UserInterface
    {
        $data = json_decode($owner, true);
        $user = null;

        try {
            if (is_array($data) && isset($data['class'], $data['id']) && is_string($data['class']) && class_exists($data['class'])) {
                $user = $this->registry?->getManagerForClass($data['class'])?->find($data['class'], $data['id']);
            } elseif (is_array($data) && isset($data['user'])) {
                // written by keep(), in a file only the application writes
                $user = unserialize((string) base64_decode((string) $data['user'], true));
            }
        } catch (Throwable $e) {
            throw new ExportException('The user of the export cannot be loaded: ' . $e->getMessage(), 0, $e);
        }

        return $user instanceof UserInterface ? $user : throw new ExportException('The user who asked for the export is no more.');
    }
}
