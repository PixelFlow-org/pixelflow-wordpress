/** External libraries */
import { useEffect, ReactElement } from 'react';
import { createPortal } from 'react-dom';

/** UI Components */
import { Button } from '@pixelflow-org/plugin-ui';

/** Hooks */
import { useSettingsContext } from '@/features/settings/contexts/useSettingsContext.ts';

/** Utils */
import { getPendingOnboardingSteps, OnboardingStep } from '@/features/home/utils/onboarding-steps';

/** Types */
type TrackingOnboardingModalProps = {
  onClose: () => void;
};

/** Settings keys a step answers, and the tracking key "Enable" turns on */
const STEP_KEYS = {
  woo: { tracking: 'woo_enabled', answer: 'onboarding_woo_answered' },
  forms: { tracking: 'forms_enabled', answer: 'onboarding_forms_answered' },
} as const;

const WOO_TEXT = 'Send add to cart, checkout and purchase events from your store.';
const WOO_WARNING =
  'If PixelFlow URL triggers already send these events, for example on the order-received page, remove them, or the events will be counted twice.';
const FORMS_WARNING =
  'If PixelFlow selector or thank-you-page triggers already track these forms, remove them, or submissions will be counted twice.';

/**
 * Tracking onboarding modal
 * @description One-time window offering WooCommerce and form tracking, one pending step at a
 * time. "Enable" and "Skip" save the answer at once; closing saves nothing. Like the Start Setup
 * modal it is a portal that closes on Escape and on a click outside.
 * @param props.onClose - Called when the owner closes the window without answering
 * @returns The window, or null when no step is pending
 */
const TrackingOnboardingModal = ({
  onClose,
}: TrackingOnboardingModalProps): ReactElement | null => {
  const {
    generalOptions,
    isWooCommerceActive,
    activeFormPlugins,
    isSaving,
    updateGeneralOption,
    saveSettings,
  } = useSettingsContext();

  const step: OnboardingStep | undefined = getPendingOnboardingSteps(
    generalOptions,
    isWooCommerceActive,
    activeFormPlugins
  )[0];

  // Handle ESC key press to close modal
  useEffect(() => {
    if (!step) return;

    const handleEscape = (event: KeyboardEvent): void => {
      if (event.key === 'Escape') {
        onClose();
      }
    };

    document.addEventListener('keydown', handleEscape);
    return () => {
      document.removeEventListener('keydown', handleEscape);
    };
  }, [step, onClose]);

  if (!step) return null;

  /**
   * Save the answer of the current step, with tracking turned on when enabling
   * @param enable - True for "Enable", false for "Skip"
   */
  const answer = async (enable: boolean): Promise<void> => {
    const keys = STEP_KEYS[step];
    const override = enable ? { [keys.tracking]: 1, [keys.answer]: 1 } : { [keys.answer]: 1 };
    if (enable) {
      updateGeneralOption(keys.tracking, 1);
    }
    updateGeneralOption(keys.answer, 1);
    await saveSettings({ generalOptionsOverride: override });
  };

  // Handle overlay click to close modal
  const handleOverlayClick = (event: React.MouseEvent<HTMLDivElement>): void => {
    if (event.target === event.currentTarget) {
      onClose();
    }
  };

  const isWooStep = step === 'woo';
  const title = isWooStep ? 'Track WooCommerce events?' : 'Track form submissions?';
  const text = isWooStep
    ? WOO_TEXT
    : `Send submissions from ${activeFormPlugins
        .map((plugin) => plugin.label)
        .join(
          ', '
        )} as Meta events. Forms PixelFlow cannot map with confidence wait for your confirmation on the Form Settings tab.`;
  const warning = isWooStep ? WOO_WARNING : FORMS_WARNING;

  return createPortal(
    <div
      className="tracking-onboarding-modal-pf fixed inset-0 z-101 bg-black/40 backdrop-blur-sm"
      onClick={handleOverlayClick}
      role="dialog"
      aria-modal="true"
      aria-labelledby="tracking-onboarding-modal-title"
    >
      <div
        className="fixed top-1/2 left-1/2 z-102 !w-[360px] -translate-x-1/2 -translate-y-1/2 rounded-2xl flex flex-col pf-modal"
        onClick={(e) => e.stopPropagation()}
      >
        {/* Modal Header */}
        <div className="flex !w-full flex-row items-center justify-between gap-3 !rounded-t-[14px] !border-b !border-secondary !px-5 !py-3 pf-modal__header">
          <span
            id="tracking-onboarding-modal-title"
            className="!font-magnetik !text-[16px] !leading-5 !font-semibold !tracking-[-0.006em] pf-modal__header-text text-foreground"
          >
            {title}
          </span>
          <button
            type="button"
            aria-label="Close"
            className="text-foreground cursor-pointer text-[18px] leading-none"
            onClick={onClose}
          >
            <span aria-hidden="true">×</span>
          </button>
        </div>
        {/* Modal Body */}
        <div className="pf-modal__body flex !w-full flex-col items-start justify-center gap-3 !px-5 !py-3">
          <p className="text-foreground text-[14px]">{text}</p>
          <p className="text-foreground text-[13px]">{warning}</p>
        </div>
        {/* Modal Footer */}
        <div className="flex !w-full flex-row items-center justify-center gap-3 !rounded-b-[14px] !border-t !border-secondary !px-5 !py-3 pf-modal__footer">
          <Button.Root
            variant="primary"
            mode="filled"
            size="small"
            disabled={isSaving}
            onClick={() => answer(true)}
          >
            Enable
          </Button.Root>
          <Button.Root
            variant="primary"
            mode="stroke"
            size="small"
            disabled={isSaving}
            onClick={() => answer(false)}
          >
            Skip
          </Button.Root>
        </div>
      </div>
    </div>,
    document.body
  );
};

export default TrackingOnboardingModal;
