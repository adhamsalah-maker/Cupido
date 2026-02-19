<?php

namespace App\Repository;

use App\Entity\Conversation;
use App\Entity\Message;
use App\Entity\Utilisateur;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class MessageRepository extends ServiceEntityRepository {
    public function __construct(ManagerRegistry $registry) {
        parent::__construct($registry, Message::class);
    }

    // Find messages by conversation
    public function findByConversation(Conversation $conversation, int $limit = 50): array {
        return $this->createQueryBuilder('m')
            ->where('m.conversation = :conv')
            ->setParameter('conv', $conversation)
            ->orderBy('m.dateEnvoi', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    // Mark messages as read
    public function markAsRead(Conversation $conversation, Utilisateur $reader): void {
        $this->createQueryBuilder('m')
            ->update()
            ->set('m.lu', ':true')
            ->set('m.dateLecture', ':now')
            ->where('m.conversation = :conv')
            ->andWhere('m.auteur != :reader')
            ->andWhere('m.lu = :false')
            ->setParameter('conv', $conversation)
            ->setParameter('reader', $reader)
            ->setParameter('true', true)
            ->setParameter('false', false)
            ->setParameter('now', new \DateTimeImmutable())
            ->getQuery()
            ->execute();
    }
}
