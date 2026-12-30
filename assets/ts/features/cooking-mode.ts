// =============================================================================
// cooking-mode.ts — Mode Cuisine plein écran (Step-by-Step, Wake Lock, Minuteur)
// =============================================================================

import type { RecipeStep } from '../types';

interface WakeLockSentinelLike {
  release: () => Promise<void>;
}

interface NavigatorWithWakeLock {
  wakeLock?: {
    request: (type: 'screen') => Promise<WakeLockSentinelLike>;
  };
}

const isRecipeStep = (value: unknown): value is RecipeStep => {
  if (typeof value !== 'object' || value === null) return false;
  const candidate = value as Record<string, unknown>;
  return typeof candidate['order'] === 'number' && typeof candidate['instruction'] === 'string';
};

const parseSteps = (raw: string | undefined): RecipeStep[] => {
  if (!raw) return [];
  try {
    const parsed: unknown = JSON.parse(raw);
    return Array.isArray(parsed) ? parsed.filter(isRecipeStep) : [];
  } catch {
    return [];
  }
};

const formatTimer = (totalSeconds: number): string => {
  const safe = Math.max(0, Math.floor(totalSeconds));
  const minutes = Math.floor(safe / 60);
  const seconds = safe % 60;
  return `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
};

export const mountCookingMode = (): void => {
  const modal = document.querySelector<HTMLElement>('[data-kk-cooking-modal]');
  if (!modal) return;

  const steps = parseSteps(modal.dataset['steps']);
  if (steps.length === 0) return;

  const progressEl = modal.querySelector<HTMLElement>('[data-kk-cooking-progress]');
  const countEl = modal.querySelector<HTMLElement>('[data-kk-cooking-step-count]');
  const instructionEl = modal.querySelector<HTMLElement>('[data-kk-cooking-instruction]');
  const stepTimerBtn = modal.querySelector<HTMLButtonElement>('[data-kk-cooking-step-timer]');
  const prevBtn = modal.querySelector<HTMLButtonElement>('[data-kk-cooking-prev]');
  const nextBtn = modal.querySelector<HTMLButtonElement>('[data-kk-cooking-next]');
  const closeBtn = modal.querySelector<HTMLButtonElement>('[data-kk-cooking-close]');
  const wakeStatusEl = modal.querySelector<HTMLElement>('[data-kk-wake-status]');

  const timerBox = modal.querySelector<HTMLElement>('[data-kk-timer]');
  const timerDisplay = modal.querySelector<HTMLElement>('[data-kk-timer-display]');
  const timerToggleBtn = modal.querySelector<HTMLButtonElement>('[data-kk-timer-toggle]');
  const timerResetBtn = modal.querySelector<HTMLButtonElement>('[data-kk-timer-reset]');

  let stepIndex = 0;
  let wakeSentinel: WakeLockSentinelLike | null = null;
  let initialTimerSeconds = 300;
  let remainingSeconds = 300;
  let timerInterval: number | null = null;

  const updateTimerUi = (): void => {
    if (timerDisplay) {
      timerDisplay.textContent = formatTimer(remainingSeconds);
    }
    const isRunning = timerInterval !== null;
    const isDone = remainingSeconds === 0 && !isRunning;
    timerBox?.classList.toggle('is-running', isRunning);
    timerBox?.classList.toggle('is-done', isDone);
    if (timerToggleBtn) {
      timerToggleBtn.textContent = isRunning ? 'Pause' : remainingSeconds === 0 ? 'Terminé' : 'Démarrer';
    }
  };

  const stopTimer = (): void => {
    if (timerInterval !== null) {
      window.clearInterval(timerInterval);
      timerInterval = null;
    }
    updateTimerUi();
  };

  const setTimerMinutes = (minutes: number, autoStart = false): void => {
    stopTimer();
    initialTimerSeconds = Math.max(60, Math.round(minutes * 60));
    remainingSeconds = initialTimerSeconds;
    updateTimerUi();
    if (autoStart) {
      toggleTimer();
    }
  };

  const toggleTimer = (): void => {
    if (timerInterval !== null) {
      stopTimer();
      return;
    }
    if (remainingSeconds <= 0) {
      remainingSeconds = initialTimerSeconds;
    }
    timerInterval = window.setInterval(() => {
      remainingSeconds = Math.max(0, remainingSeconds - 1);
      if (remainingSeconds === 0) {
        stopTimer();
      } else {
        updateTimerUi();
      }
    }, 1000);
    updateTimerUi();
  };

  const renderStep = (): void => {
    const step = steps[stepIndex];
    if (!step) return;

    const percent = Math.round(((stepIndex + 1) / steps.length) * 100);
    if (progressEl) progressEl.style.inlineSize = `${percent}%`;
    if (countEl) countEl.textContent = `Étape ${stepIndex + 1} / ${steps.length}`;
    if (instructionEl) instructionEl.textContent = step.instruction;

    if (stepTimerBtn) {
      if (typeof step.durationMinutes === 'number' && step.durationMinutes > 0) {
        stepTimerBtn.hidden = false;
        stepTimerBtn.textContent = `⏱ Lancer ${step.durationMinutes} min pour cette étape`;
        stepTimerBtn.dataset['minutes'] = String(step.durationMinutes);
      } else {
        stepTimerBtn.hidden = true;
      }
    }

    if (prevBtn) prevBtn.disabled = stepIndex <= 0;
    if (nextBtn) {
      nextBtn.textContent = stepIndex >= steps.length - 1 ? 'Terminer la recette ✓' : 'Étape suivante →';
    }
  };

  const acquireWakeLock = async (): Promise<void> => {
    const nav = navigator as unknown as NavigatorWithWakeLock;
    if (!nav.wakeLock) return;
    try {
      wakeSentinel = await nav.wakeLock.request('screen');
      if (wakeStatusEl) wakeStatusEl.textContent = 'Écran maintenu allumé';
    } catch {
      if (wakeStatusEl) wakeStatusEl.textContent = '';
    }
  };

  const releaseWakeLock = async (): Promise<void> => {
    if (!wakeSentinel) return;
    try {
      await wakeSentinel.release();
    } catch {
      // Ignoré
    }
    wakeSentinel = null;
    if (wakeStatusEl) wakeStatusEl.textContent = '';
  };

  const openCooking = (): void => {
    modal.hidden = false;
    document.body.style.overflow = 'hidden';
    renderStep();
    updateTimerUi();
    void acquireWakeLock();
    if (typeof modal.requestFullscreen === 'function' && !document.fullscreenElement) {
      void modal.requestFullscreen().catch(() => undefined);
    }
  };

  const closeCooking = (): void => {
    modal.hidden = true;
    document.body.style.overflow = '';
    stopTimer();
    void releaseWakeLock();
    if (document.fullscreenElement && typeof document.exitFullscreen === 'function') {
      void document.exitFullscreen().catch(() => undefined);
    }
  };

  document.querySelectorAll<HTMLElement>('[data-kk-cooking-open]').forEach((btn) => {
    btn.addEventListener('click', openCooking);
  });

  closeBtn?.addEventListener('click', closeCooking);

  prevBtn?.addEventListener('click', () => {
    if (stepIndex > 0) {
      stepIndex -= 1;
      renderStep();
    }
  });

  nextBtn?.addEventListener('click', () => {
    if (stepIndex < steps.length - 1) {
      stepIndex += 1;
      renderStep();
    } else {
      closeCooking();
    }
  });

  stepTimerBtn?.addEventListener('click', () => {
    const minutes = Number(stepTimerBtn.dataset['minutes'] ?? '0');
    if (minutes > 0) {
      setTimerMinutes(minutes, true);
    }
  });

  modal.querySelectorAll<HTMLButtonElement>('[data-kk-timer-preset]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const minutes = Number(btn.dataset['kkTimerPreset'] ?? '5');
      setTimerMinutes(minutes, false);
    });
  });

  timerToggleBtn?.addEventListener('click', toggleTimer);
  timerResetBtn?.addEventListener('click', () => {
    stopTimer();
    remainingSeconds = initialTimerSeconds;
    updateTimerUi();
  });

  modal.querySelectorAll<HTMLInputElement>('[data-kk-cooking-check]').forEach((checkbox) => {
    checkbox.addEventListener('change', () => {
      checkbox.closest('label')?.classList.toggle('is-done', checkbox.checked);
    });
  });

  document.addEventListener('keydown', (event) => {
    if (modal.hidden) return;
    if (event.key === 'Escape') {
      event.preventDefault();
      closeCooking();
    } else if (event.key === 'ArrowRight') {
      event.preventDefault();
      if (stepIndex < steps.length - 1) {
        stepIndex += 1;
        renderStep();
      }
    } else if (event.key === 'ArrowLeft') {
      event.preventDefault();
      if (stepIndex > 0) {
        stepIndex -= 1;
        renderStep();
      }
    } else if (event.key === ' ' && !(event.target instanceof HTMLInputElement)) {
      event.preventDefault();
      toggleTimer();
    }
  });
};
