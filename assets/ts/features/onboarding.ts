// =============================================================================
// onboarding.ts — Parcours d'onboarding en 3 étapes + raccourci Profil Couple
// =============================================================================

import { api, getErrorMessage } from '../api/client';
import { COUPLE_PROFILE_DIETS, type DietTag, type NutritionalGoal } from '../domain/enums';

export const mountOnboarding = (): void => {
  const root = document.querySelector<HTMLElement>('[data-kk-onboarding]');
  if (!root) return;

  const form = root.querySelector<HTMLFormElement>('[data-kk-onboarding-form]');
  const steps = [...root.querySelectorAll<HTMLElement>('[data-kk-onboarding-step]')];
  const dots = [...root.querySelectorAll<HTMLElement>('[data-kk-step-dot]')];
  const prevBtn = root.querySelector<HTMLButtonElement>('[data-kk-step-prev]');
  const nextBtn = root.querySelector<HTMLButtonElement>('[data-kk-step-next]');
  const submitBtn = root.querySelector<HTMLButtonElement>('[data-kk-step-submit]');
  const coupleBtn = root.querySelector<HTMLButtonElement>('[data-kk-couple-shortcut]');
  const errorEl = root.querySelector<HTMLElement>('[data-kk-onboarding-error]');
  const bannedSelect = root.querySelector<HTMLSelectElement>('[data-kk-banned-select]');

  let currentStep = 0;

  const getSelectedDiets = (): DietTag[] =>
    [...root.querySelectorAll<HTMLInputElement>('[data-kk-onboarding-diet]:checked')].map(
      (el) => el.value as DietTag,
    );

  const syncCoupleState = (): void => {
    if (!coupleBtn) return;
    const diets = getSelectedDiets();
    const isCouple =
      diets.length === COUPLE_PROFILE_DIETS.length &&
      COUPLE_PROFILE_DIETS.every((diet) => diets.includes(diet));
    coupleBtn.classList.toggle('is-selected', isCouple);
  };

  const showStep = (next: number): void => {
    currentStep = Math.max(0, Math.min(steps.length - 1, next));
    steps.forEach((pane, idx) => {
      pane.hidden = idx !== currentStep;
    });
    dots.forEach((dot, idx) => {
      dot.classList.toggle('active', idx === currentStep);
      dot.classList.toggle('done', idx < currentStep);
    });
    if (prevBtn) prevBtn.hidden = currentStep === 0;
    if (nextBtn) nextBtn.hidden = currentStep >= steps.length - 1;
    if (submitBtn) submitBtn.hidden = currentStep < steps.length - 1;
  };

  coupleBtn?.addEventListener('click', () => {
    const checkboxes = [
      ...root.querySelectorAll<HTMLInputElement>('[data-kk-onboarding-diet]'),
    ];
    const alreadyCouple = coupleBtn.classList.contains('is-selected');
    checkboxes.forEach((cb) => {
      cb.checked = !alreadyCouple && COUPLE_PROFILE_DIETS.includes(cb.value as DietTag);
    });
    syncCoupleState();
  });

  root.querySelectorAll<HTMLInputElement>('[data-kk-onboarding-diet]').forEach((cb) => {
    cb.addEventListener('change', syncCoupleState);
  });

  root.querySelectorAll<HTMLElement>('[data-kk-goal-card]').forEach((card) => {
    const radio = card.querySelector<HTMLInputElement>('input[type="radio"]');
    radio?.addEventListener('change', () => {
      root.querySelectorAll<HTMLElement>('[data-kk-goal-card]').forEach((other) => {
        const input = other.querySelector<HTMLInputElement>('input[type="radio"]');
        other.classList.toggle('is-selected', Boolean(input?.checked));
      });
    });
  });

  prevBtn?.addEventListener('click', () => {
    showStep(currentStep - 1);
  });
  nextBtn?.addEventListener('click', () => {
    showStep(currentStep + 1);
  });

  form?.addEventListener('submit', (event) => {
    event.preventDefault();
    if (errorEl) errorEl.hidden = true;
    if (submitBtn) submitBtn.disabled = true;

    const goalInput = form.querySelector<HTMLInputElement>(
      'input[name="nutritionalGoal"]:checked',
    );
    const servingsInput = form.querySelector<HTMLInputElement>(
      'input[name="defaultServings"]',
    );

    const excludedIngredientIds = bannedSelect
      ? Array.from(bannedSelect.selectedOptions)
          .map((opt) => opt.value)
          .filter((val) => val !== '')
      : [];

    const payload = {
      defaultDiets: getSelectedDiets(),
      nutritionalGoal: (goalInput?.value ?? 'BALANCE') as NutritionalGoal,
      defaultServings: Math.max(1, Math.min(12, Number(servingsInput?.value ?? '2'))),
      excludedIngredientIds,
      onboardingCompleted: true,
    };

    void api
      .patch('/me/preferences', payload)
      .then(() => {
        window.location.assign('/mon-espace/frigo');
      })
      .catch((err: unknown) => {
        if (errorEl) {
          errorEl.textContent = getErrorMessage(err);
          errorEl.hidden = false;
        }
        if (submitBtn) submitBtn.disabled = false;
      });
  });

  syncCoupleState();
  showStep(0);
};
