import { clsx, type ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

/** Merge class names (clsx + tailwind-merge). Accepts strings, arrays, objects, falsy values. */
export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}
