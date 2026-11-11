<?php
namespace App\Domain\Auth;
enum OtpPurpose: string {
    case Registration='registration';
    case Login='login';
    case PasswordReset='password_reset';
    case GsmSupporter='gsm_supporter';
}
