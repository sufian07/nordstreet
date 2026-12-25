<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\StaffMember;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\When;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/** Two made-up people with a well-known password, so this command exists in development only. */
#[When('dev')]
#[AsCommand('app:load-demo', 'Adds two made-up staff members for trying the app locally')]
final readonly class LoadDemo
{
    public function __construct(private EntityManagerInterface $em, private UserPasswordHasherInterface $hasher)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        if ($this->em->getRepository(StaffMember::class)->count() > 0) {
            $io->note('There are staff members already, so nothing was added.');

            return Command::SUCCESS;
        }
        $ana = new StaffMember('Ana Example', 'ana', 'ana@example.com', 'Europe/Paris', true, 30);
        $ben = new StaffMember('Ben Example', 'ben', 'ben@example.com', 'Asia/Tokyo', false, 60);
        foreach ([$ana, $ben] as $staff) {
            $staff->setPassword($this->hasher->hashPassword($staff, 'local-demo-only'));
            for ($weekday = 1; $weekday <= 5; ++$weekday) {
                $staff->open($weekday, 9 * 60, 17 * 60);
            }
            $this->em->persist($staff);
        }
        $this->em->flush();
        $io->success('Sign in at /login as ana@example.com (admin) or ben@example.com. The password is local-demo-only.');

        return Command::SUCCESS;
    }
}
