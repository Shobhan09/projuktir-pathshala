import { useLanguage } from '../../context/LanguageContext';
import { courseCardText } from '../../content/sections';
import { courseLink, findCategory, findType, getDiscount, getLength } from '../../utils/courses';
import { useWishlist } from '../../hooks/useWishlist';
import SmartLink from '../SmartLink/SmartLink';
import Stars from '../Stars/Stars';
import './CourseCard.css';

/* order             number of the card in the list, the cards appear one after another
   onWishlistChange  gets true or false after the heart is clicked, or an error (optional) */
export default function CourseCard({ course, order = 0, onWishlistChange }) {
    const { t, formatNumber } = useLanguage();
    const length = getLength(course);
    const { isSaved, toggle } = useWishlist(course.id, onWishlistChange);

    const text = courseCardText;
    const category = findCategory(course.category);
    const type = findType(course.type);
    const discount = getDiscount(course);
    const link = courseLink(course);
    const mentorName = t(course.mentor);

    return (
        <article className="course-card" style={{ animationDelay: `${order * 50}ms` }}>
            <SmartLink link={link} className="course-card-photo">
                <img src={course.image} alt={course.title} loading="lazy" />

                <span className={`course-type ${course.type}`}>
                    {course.type !== 'live' && <i className={type.icon}></i>}
                    {t(type.name)}
                </span>

                {course.label === 'best' && <span className="course-flag">★ {t(text.best)}</span>}
                {course.label === 'new' && <span className="course-flag new">✦ {t(text.new)}</span>}

                {discount > 0 && (
                    <span className="course-discount">
                        {formatNumber(discount)}% {t(text.discount)}
                    </span>
                )}
            </SmartLink>

            <button
                type="button"
                className={isSaved ? 'wishlist-button active' : 'wishlist-button'}
                aria-label="Wishlist"
                aria-pressed={isSaved}
                onClick={toggle}
            >
                <i className={isSaved ? 'fa-solid fa-heart' : 'fa-regular fa-heart'}></i>
            </button>

            <div className="course-card-body">
                <span className="course-category">
                    <i className={category.icon}></i>
                    {t(category.name)}
                </span>

                <h3>
                    <SmartLink link={link}>{course.title}</SmartLink>
                </h3>

                <div className="course-info">
                    <span>
                        <i className="fa-solid fa-video"></i>
                        {formatNumber(course.classes)} {t(text.classes)}
                    </span>
                    <span>
                        <i className="fa-regular fa-calendar"></i>
                        {formatNumber(length.count)} {t(text[length.unit])}
                    </span>
                    <span>
                        <i className="fa-solid fa-user-group"></i>
                        {formatNumber(course.students)}
                    </span>
                </div>

                <div className="course-rating">
                    {course.reviews > 0 ? (
                        <>
                            <b>{course.rating.toFixed(1)}</b>
                            <Stars rating={course.rating} />
                            <small>
                                ({formatNumber(course.reviews)} {t(text.reviews)})
                            </small>
                        </>
                    ) : (
                        <small>{t(text.noReviews)}</small>
                    )}
                </div>

                <div className="course-mentor">
                    <span className="course-mentor-letter">{mentorName.charAt(0)}</span>
                    {mentorName}
                </div>

                <div className="course-card-bottom">
                    <div className="course-price">
                        {course.oldPrice > course.price && <del>৳{formatNumber(course.oldPrice)}</del>}
                        {course.price === 0 ? (
                            <b className="course-price-free">{t(text.free)}</b>
                        ) : (
                            <b>৳{formatNumber(course.price)}</b>
                        )}
                    </div>

                    <SmartLink link={link} className="course-details-button">
                        {t(text.details)}
                        <i className="fa-solid fa-arrow-right"></i>
                    </SmartLink>
                </div>
            </div>
        </article>
    );
}
