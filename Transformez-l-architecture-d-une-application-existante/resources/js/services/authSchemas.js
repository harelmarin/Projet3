import { z } from 'zod';

const email = z.email('The email field must be a valid email address.');

const newPassword = z
    .string()
    .min(8, 'The password field must be at least 8 characters.')
    .regex(/\p{L}/u, 'The password field must contain at least one letter.')
    .regex(/\p{N}/u, 'The password field must contain at least one number.');

const confirmed = (values) => values.password === values.password_confirmation;

const confirmationError = {
    message: 'The password field confirmation does not match.',
    path: ['password_confirmation'],
};

export const loginSchema = z.object({
    email,
    password: z.string().min(1, 'The password field is required.'),
});

export const registerSchema = z
    .object({
        name: z.string().trim().min(1, 'The name field is required.').max(255, 'The name field must not be greater than 255 characters.'),
        email,
        password: newPassword,
        password_confirmation: z.string(),
    })
    .refine(confirmed, confirmationError);

export const forgotPasswordSchema = z.object({ email });

export const resetPasswordSchema = z
    .object({
        email,
        password: newPassword,
        password_confirmation: z.string(),
    })
    .refine(confirmed, confirmationError);
