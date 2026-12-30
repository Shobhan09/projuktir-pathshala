import { useRef } from 'react';
import { useAccount } from '../context/AccountContext';
import { useLocation, useNavigate } from '../router/router';

/* The heart of a course. The list is in the account of the student.
   Without an account the visitor signs up or logs in first: then the course is added and this page is back.

   const { isSaved, toggle } = useWishlist(course.id, showMessage);
   onChange  gets true or false after a change, and the error when it did not work */
export function useWishlist(courseId, onChange) {
    const { user, changeWishlist } = useAccount();
    const { pathname, search } = useLocation();
    const navigate = useNavigate();
    const isBusy = useRef(false);
    const isSaved = Boolean(user?.wishlist?.includes(courseId));

    async function toggle() {
        if (!user) {
            navigate('/sign-in?mode=signup', { state: { next: pathname + search, wishlist: courseId } });
            return;
        }
        if (isBusy.current) return;

        isBusy.current = true;
        try {
            await changeWishlist(courseId, !isSaved);
            onChange?.(!isSaved);
        } catch (error) {
            onChange?.(isSaved, error);
        } finally {
            isBusy.current = false;
        }
    }

    return { isSaved, toggle };
}
