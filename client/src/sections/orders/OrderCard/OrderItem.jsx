import { useLanguage } from '../../../context/LanguageContext';
import { batches, cartPage, ordersPage } from '../../../content/sections';
import { courseLink, findCategory, findCourse, findMode } from '../../../utils/courses';
import SmartLink from '../../../components/SmartLink/SmartLink';

/* One course of an order, with its photo */
export default function OrderItem({ item }) {
    const { t, formatNumber } = useLanguage();
    const { courseId, title, mode, batch, price, isClosed } = item;
    const course = findCourse(courseId);
    const link = courseLink(course ?? { id: courseId });

    return (
        <li className="order-item">
            <SmartLink link={link} className="order-item-photo">
                {course && <img src={course.image} alt="" loading="lazy" />}
            </SmartLink>

            <div className="order-item-text">
                {course && <small>{t(findCategory(course.category)?.name)}</small>}
                <h4>
                    <SmartLink link={link}>{title}</SmartLink>
                </h4>
                <span className={`order-mode ${mode}`}>{t(findMode(mode).name)}</span>
                {batch && (
                    <span className="order-batch">
                        {t(batches.batchText)} {batch}
                    </span>
                )}
                {isClosed && <span className="order-closed">{t(ordersPage.cancelled)}</span>}
            </div>

            <b>{price === 0 ? t(cartPage.free) : `৳${formatNumber(price)}`}</b>
        </li>
    );
}
