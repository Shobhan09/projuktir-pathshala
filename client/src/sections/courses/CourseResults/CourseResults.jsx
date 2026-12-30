import { useLanguage } from '../../../context/LanguageContext';
import { coursesPage } from '../../../content/sections';
import { useToast } from '../../../hooks/useToast';
import CourseCard from '../../../components/CourseCard/CourseCard';
import Button from '../../../components/Button/Button';
import EmptyMessage from '../../../components/EmptyMessage/EmptyMessage';
import './CourseResults.css';

export default function CourseResults({ browser }) {
    const { t, formatNumber } = useLanguage();
    const [toast, showToast] = useToast();
    const otherGroup = coursesPage.groups.find(({ id }) => id !== browser.filters.group && browser.countInGroup(id) > 0);

    function showWishlistMessage(isSaved, error) {
        showToast(t(error?.text ?? (isSaved ? coursesPage.addedToWishlist : coursesPage.removedFromWishlist)));
    }

    return (
        <>
            <div className={`course-results ${browser.view}`}>
                {browser.visibleCourses.map((course, index) => (
                    <CourseCard
                        key={course.id}
                        course={course}
                        order={index}
                        onWishlistChange={showWishlistMessage}
                    />
                ))}
            </div>

            {browser.foundCount === 0 && (
                <EmptyMessage
                    icon="fa-solid fa-magnifying-glass"
                    title={t(coursesPage.nothingFound.title)}
                    text={t(coursesPage.nothingFound.text)}
                >
                    {otherGroup && (
                        <Button iconFirst={otherGroup.icon} onClick={() => browser.chooseGroup(otherGroup.id)}>
                            {t(otherGroup.name)} ({formatNumber(browser.countInGroup(otherGroup.id))})
                        </Button>
                    )}
                    <Button color={otherGroup ? 'outline' : 'primary'} onClick={browser.resetFilters}>
                        {t(coursesPage.nothingFound.button)}
                    </Button>
                </EmptyMessage>
            )}

            {browser.hasMore && (
                <div className="show-more">
                    <Button color="outline" iconFirst="fa-solid fa-plus" onClick={browser.showMore}>
                        {t(coursesPage.showMore)}
                    </Button>
                </div>
            )}

            {toast}
        </>
    );
}
