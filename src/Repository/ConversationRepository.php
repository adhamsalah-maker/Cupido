<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Conversation;
use App\Entity\Utilisateur;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

class ConversationRepository extends ServiceEntityRepository {
    public function __construct(ManagerRegistry $registry) {
        parent::__construct($registry, Conversation::class);
    }

    // Find all conversations for a user, ordered by latest message activity
    public function findForUser(Utilisateur $user): array {
        return $this->createQueryBuilder('c')
            ->addSelect('(SELECT MAX(m.dateEnvoi) FROM App\Entity\Message m WHERE m.conversation = c) AS HIDDEN lastActivity')
            ->where('c.utilisateur1 = :u OR c.utilisateur2 = :u')
            ->setParameter('u', $user)
            ->orderBy('lastActivity', 'DESC')
            ->getQuery()
            ->getResult();
    }

    // Find a conversation between two users
    public function findBetween(Utilisateur $a, Utilisateur $b): ?Conversation {
        $ids = [$a->getId(), $b->getId()];
        sort($ids);

        return $this->createQueryBuilder('c')
            ->where('c.utilisateur1 = :u1 AND c.utilisateur2 = :u2')
            ->setParameter('u1', $ids[0])
            ->setParameter('u2', $ids[1])
            ->getQuery()
            ->getOneOrNullResult();
    }


    // Find or create a conversation between two users
    public function findOrCreate(Utilisateur $a, Utilisateur $b, EntityManagerInterface $em): Conversation {
        $conversation = $this->findBetween($a, $b);

        if (!$conversation) {
            // CONVENTION: we store teh users always the same way: USER1_USER2 where USER1 < USER2
            // if user A send a message to user B, we create a conversation (A,B)
            // if user B send a message to user A, we create another conversation (B,A) (WE DONT WANT THAT)
            // so we sort the users by their id
            if ($a->getId() > $b->getId()) {
                $temp = $a;
                $a    = $b;
                $b    = $temp;
            }

            $conversation = new Conversation($a, $b);
            $em->persist($conversation);
            $em->flush();
        }

        return $conversation;
    }
}
