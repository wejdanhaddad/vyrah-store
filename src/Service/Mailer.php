<?php
namespace App\Service;

use App\Entity\User;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Twig\Environment;

class Mailer
{
    private $mailer;

    private $twig;

    public function __construct(MailerInterface $mailer, Environment $twig)
    {
        $this->mailer = $mailer;
        $this->twig = $twig;
    }

    public function orderConfirmation(User $user)
    {
        $message = (new Email())
            ->subject('Confirmation de commande')
            ->from('send@example.com')
            ->to($user->getEmail())
            ->html(
                $this->twig->render('emails/order_confirmation.html.twig'),
            );

        $this->mailer->send($message);
    }
}
