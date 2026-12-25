<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\StaffMember;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\String\Slugger\AsciiSlugger;

#[AsCommand('app:create-staff', 'Adds someone who can be booked, working Monday to Friday, 09:00 to 17:00')]
final readonly class CreateStaff
{
    public function __construct(private EntityManagerInterface $em, private UserPasswordHasherInterface $hasher)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Their name')] string $name,
        #[Argument('The email address they sign in with')] string $email,
        #[Option('Their time zone, such as Europe/Paris')] string $timezone = 'UTC',
        #[Option('Can see and cancel everyone\'s bookings')] bool $admin = false,
    ): int {
        $slug = new AsciiSlugger()->slug($name)->lower()->toString();
        if ('' === $slug || false === filter_var($email, \FILTER_VALIDATE_EMAIL) || !\in_array($timezone, \DateTimeZone::listIdentifiers(), true)) {
            $io->error('Check the name, email address and time zone.');

            return Command::INVALID;
        }
        // Asked for, and not an argument, so it does not end up in the shell history.
        $password = $io->askHidden('Password, at least 12 characters', static fn (#[\SensitiveParameter] ?string $value) => mb_strlen($value ?? '') >= 12
            ? $value
            : throw new \RuntimeException('The password is too short.'));
        \assert(\is_string($password));

        $staff = new StaffMember($name, $slug, $email, $timezone, $admin);
        $staff->setPassword($this->hasher->hashPassword($staff, $password));
        for ($weekday = 1; $weekday <= 5; ++$weekday) {
            $staff->open($weekday, 9 * 60, 17 * 60);
        }
        try {
            $this->em->persist($staff);
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            $io->error('Someone already has this name or email address.');

            return Command::FAILURE;
        }
        $io->success(\sprintf('%s can be booked at /book/%s.', $name, $slug));

        return Command::SUCCESS;
    }
}
