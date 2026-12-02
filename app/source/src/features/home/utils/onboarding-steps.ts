/**
 * @fileoverview Steps of the tracking onboarding window
 * @description A step is pending while its plugin is active and its answer is not stored.
 * The window shows the pending steps in order, WooCommerce first.
 */

/** Types */
import type {
  ActiveFormPlugin,
  PixelFlowGeneralOptions,
} from '@/features/settings/types/settings.types.ts';

export type OnboardingStep = 'woo' | 'forms';

/**
 * Pending steps of the onboarding window
 * @param generalOptions - The settings copy of the page
 * @param isWooCommerceActive - Whether WooCommerce is active on the site
 * @param activeFormPlugins - Supported form plugins active on the site
 * @returns The steps still to be answered, in display order
 */
export function getPendingOnboardingSteps(
  generalOptions: PixelFlowGeneralOptions,
  isWooCommerceActive: boolean,
  activeFormPlugins: ActiveFormPlugin[]
): OnboardingStep[] {
  const steps: OnboardingStep[] = [];
  if (isWooCommerceActive && !generalOptions.onboarding_woo_answered) {
    steps.push('woo');
  }
  if (activeFormPlugins.length > 0 && !generalOptions.onboarding_forms_answered) {
    steps.push('forms');
  }
  return steps;
}
