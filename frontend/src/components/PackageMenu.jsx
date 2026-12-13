// A package's menu, grouped by course. Some courses can let the customer
// choose a set number of dishes from options ("choose 2 main courses").

export const COURSES = [
  { key: 'main', label: 'Main courses', short: 'Main', one: 'main course', many: 'main courses' },
  { key: 'side', label: 'Sides', short: 'Side', one: 'side', many: 'sides' },
  { key: 'dessert', label: 'Desserts', short: 'Dessert', one: 'dessert', many: 'desserts' },
  { key: 'drink', label: 'Drinks', short: 'Drink', one: 'drink', many: 'drinks' },
];

/** "2 main courses", "1 dessert". */
export function courseCount(courseKey, count) {
  const course = COURSES.find(c => c.key === courseKey);
  if (!course) return `${count}`;
  return `${count} ${count === 1 ? course.one : course.many}`;
}

/** course key -> how many options the customer picks, for courses with picks. */
export function choiceLimits(choices = []) {
  return Object.fromEntries((choices || []).map(c => [c.course, Number(c.choose_count)]));
}

/**
 * Per course: dishes always included, and (when the customer picks) the
 * options and how many to choose. Courses with no dishes are left out.
 */
export function menuGroups(items = [], choices = []) {
  const limits = choiceLimits(choices);
  return COURSES
    .map(course => {
      const inCourse = (items || []).filter(item => item.course === course.key);
      const choose = limits[course.key] || 0;
      const isOption = item => choose > 0 && item.is_choice;
      return {
        ...course,
        choose,
        included: inCourse.filter(item => !isOption(item)),
        options: inCourse.filter(isOption),
      };
    })
    .filter(group => group.included.length || group.options.length);
}

export function hasChoices(items = [], choices = []) {
  return menuGroups(items, choices).some(group => group.options.length);
}

/** One line for cards: "Lechon Kawali, Chicken Inasal and 9 more dishes". */
export function menuPreview(items = [], shown = 2) {
  if (!items.length) return '';
  const names = items.slice(0, shown).map(item => item.name);
  const rest = items.length - names.length;
  return rest > 0 ? `${names.join(', ')} and ${rest} more ${rest === 1 ? 'dish' : 'dishes'}` : names.join(', ');
}

export default function PackageMenu({ items = [], choices = [], compact = false, emptyText = 'The menu for this package will be shared by our team.' }) {
  const groups = menuGroups(items, choices);
  if (!groups.length) return <p className="pkg-menu-empty">{emptyText}</p>;

  return (
    <div className={`pkg-menu ${compact ? 'pkg-menu--compact' : ''}`}>
      {groups.map(group => (
        <section key={group.key} className="pkg-menu-group">
          <h4>{group.label}</h4>
          {group.included.length > 0 && (
            <ul>
              {group.included.map(dish => <li key={dish.name}>{dish.name}</li>)}
            </ul>
          )}
          {group.options.length > 0 && (
            <>
              <p className="pkg-menu-choose">Choose {group.choose} of {group.options.length}:</p>
              <ul className="pkg-menu-options">
                {group.options.map(dish => <li key={dish.name}>{dish.name}</li>)}
              </ul>
            </>
          )}
        </section>
      ))}
    </div>
  );
}

/**
 * Lets the customer pick their dishes. `value` is the list of chosen
 * menu_item_id values; `onChange` receives the new list.
 */
export function DishPicker({ items = [], choices = [], value = [], onChange }) {
  const groups = menuGroups(items, choices);
  const chosen = new Set(value.map(Number));

  function toggle(group, id) {
    if (chosen.has(id)) {
      onChange(value.filter(v => Number(v) !== id));
      return;
    }
    const inGroup = group.options.filter(o => chosen.has(o.menu_item_id));
    if (group.choose === 1 && inGroup.length === 1) {
      // A single pick behaves like a radio button: replace it.
      onChange([...value.filter(v => Number(v) !== inGroup[0].menu_item_id), id]);
      return;
    }
    if (inGroup.length >= group.choose) return;
    onChange([...value, id]);
  }

  return (
    <div className="dish-picker">
      {groups.map(group => {
        const picked = group.options.filter(o => chosen.has(o.menu_item_id)).length;
        const full = picked >= group.choose;
        return (
          <fieldset key={group.key} className="dish-picker-group">
            <legend>{group.label}</legend>
            {group.included.length > 0 && (
              <p className="dish-picker-included">
                <span>Included:</span> {group.included.map(d => d.name).join(', ')}
              </p>
            )}
            {group.options.length > 0 && (
              <>
                <p className={`dish-picker-count ${full ? 'is-done' : ''}`} aria-live="polite">
                  Choose {courseCount(group.key, group.choose)}: {picked} of {group.choose} chosen
                </p>
                <div className="dish-picker-options">
                  {group.options.map(dish => {
                    const on = chosen.has(dish.menu_item_id);
                    const disabled = !on && full && group.choose > 1;
                    return (
                      <label key={dish.menu_item_id} className={`dish-option ${on ? 'is-on' : ''} ${disabled ? 'is-disabled' : ''}`}>
                        <input
                          type="checkbox"
                          checked={on}
                          disabled={disabled}
                          onChange={() => toggle(group, dish.menu_item_id)}
                        />
                        <span>{dish.name}</span>
                      </label>
                    );
                  })}
                </div>
              </>
            )}
          </fieldset>
        );
      })}
    </div>
  );
}

/** The dishes recorded on a booking, as one line per course. */
export function BookingDishes({ dishes = [] }) {
  const groups = COURSES
    .map(course => ({ ...course, names: dishes.filter(d => d.course === course.key).map(d => d.name) }))
    .filter(group => group.names.length);
  if (!groups.length) return null;
  return (
    <ul className="booking-dishes">
      {groups.map(group => (
        <li key={group.key}><span>{group.short}:</span> {group.names.join(', ')}</li>
      ))}
    </ul>
  );
}

/** Picks still missing, as a message, or '' when every course is complete. */
export function missingPicks(items = [], choices = [], value = []) {
  const chosen = new Set(value.map(Number));
  for (const group of menuGroups(items, choices)) {
    if (!group.options.length) continue;
    const picked = group.options.filter(o => chosen.has(o.menu_item_id)).length;
    if (picked !== group.choose) return `Please choose ${courseCount(group.key, group.choose)}.`;
  }
  return '';
}
