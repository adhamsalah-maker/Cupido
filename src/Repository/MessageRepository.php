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

    public function findAllByConversation(Conversation $conversation): array
    {
        return $this->createQueryBuilder('m')
            ->where('m.conversation = :conv')
            ->setParameter('conv', $conversation)
            ->orderBy('m.dateEnvoi', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Returns a map of [conversationId => unreadCount] for the given conversations and user
     */
    public function countUnreadByConversation(array $conversations, Utilisateur $reader): array
    {
        if (empty($conversations)) {
            return [];
        }

        $rows = $this->createQueryBuilder('m')
            ->select('IDENTITY(m.conversation) AS conv_id, COUNT(m.id) AS unread_count')
            ->where('m.conversation IN (:convs)')
            ->andWhere('m.auteur != :reader')
            ->andWhere('m.lu = :false')
            ->setParameter('convs', $conversations)
            ->setParameter('reader', $reader)
            ->setParameter('false', false)
            ->groupBy('m.conversation')
            ->getQuery()
            ->getResult();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['conv_id']] = (int) $row['unread_count'];
        }
        return $map;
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

    /**
     * Total unread messages across all conversations for a given user
     */
    public function countTotalUnreadForUser(Utilisateur $user): int
    {
        return (int) $this->createQueryBuilder('m')
            ->select('COUNT(m.id)')
            ->join('m.conversation', 'c')
            ->where('(c.utilisateur1 = :user OR c.utilisateur2 = :user)')
            ->andWhere('m.auteur != :user')
            ->andWhere('m.lu = :false')
            ->setParameter('user', $user)
            ->setParameter('false', false)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
