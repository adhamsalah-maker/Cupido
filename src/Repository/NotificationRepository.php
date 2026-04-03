<?php

namespace App\Repository;

use App\Entity\Notification;
use App\Entity\Utilisateur;
use App\Service\NotificationManager;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Notification>
 */
class NotificationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Notification::class);
    }

    //    /**
    //     * @return Notification[] Returns an array of Notification objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('n')
    //            ->andWhere('n.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('n.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?Notification
    //    {
    //        return $this->createQueryBuilder('n')
    //            ->andWhere('n.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }

    /**
     * @return Notification[]
     */
    public function findByUser(Utilisateur $user): array
    {
        return $this->createQueryBuilder('n')
            ->andWhere('n.utilisateur = :u')
            ->andWhere('n.deletedAt IS NULL')
            ->setParameter('u', $user)
            ->orderBy('n.dateCreation', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function countUnreadByUser(Utilisateur $user): int
    {
        return (int) $this->createQueryBuilder('n')
            ->select('COUNT(n.id)')
            ->andWhere('n.deletedAt IS NULL')
            ->andWhere('n.utilisateur = :u')
            ->andWhere('n.lu = false')
            ->setParameter('u', $user)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countUnreadMatchesByUser(Utilisateur $user): int
    {
        return (int) $this->createQueryBuilder('n')
            ->select('COUNT(n.id)')
            ->andWhere('n.deletedAt IS NULL')
            ->andWhere('n.utilisateur = :u')
            ->andWhere('n.lu = false')
            ->andWhere('n.typeNotification = :type')
            ->setParameter('u', $user)
            ->setParameter('type', NotificationManager::TYPE_MATCH)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function markUnreadMatchesAsRead(Utilisateur $user): int
    {
        return $this->createQueryBuilder('n')
            ->update()
            ->set('n.lu', ':lu')
            ->andWhere('n.deletedAt IS NULL')
            ->andWhere('n.utilisateur = :u')
            ->andWhere('n.lu = false')
            ->andWhere('n.typeNotification = :type')
            ->setParameter('lu', true)
            ->setParameter('u', $user)
            ->setParameter('type', NotificationManager::TYPE_MATCH)
            ->getQuery()
            ->execute();
    }

}
