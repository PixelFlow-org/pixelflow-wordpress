/**
 * @fileoverview Activate PixelFlow component
 * @description Main toggle to enable/disable PixelFlow integration
 */

/** External libraries */
import { useState } from 'react';

/** UI Components */
import * as UI from '@pixelflow-org/plugin-ui';
import { Button } from '@pixelflow-org/plugin-ui';

/** Hooks */
import { useSettingsContext } from '@/features/settings/contexts/useSettingsContext.ts';

import { User } from '@pixelflow-org/plugin-core';

/** Components */
import Notification from '@/shared/components/Notification/Notification.tsx';

interface ActivatePixelflowProps {
  onRegenerateScript: () => void;
  user: User | null;
  /** The owner is connected, the site has a pixel and its first automatic save has ended. */
  showNotActiveWarning: boolean;
}

/**
 * ActivatePixelflow component
 * @description Provides main toggle to activate/deactivate PixelFlow and regenerate script
 * @param props - Component props
 * @param props.onRegenerateScript - Callback to regenerate the tracking script
 * @param props.showNotActiveWarning - Whether the page allows the "not active" warning; it also
 * needs "Activate PixelFlow" to be off
 * @returns ActivatePixelflow component
 */
export function ActivatePixelflow(props: ActivatePixelflowProps) {
  const { onRegenerateScript, user, showNotActiveWarning } = props;
  const { generalOptions, updateGeneralOption, saveSettings, isSaving } = useSettingsContext();

  const [regenerateScriptLoading, setRegenerateScriptLoading] = useState(false);
  const onRegenerateScriptHandle = async () => {
    setRegenerateScriptLoading(true);
    await onRegenerateScript();
    setRegenerateScriptLoading(false);
  };

  const handleToggle = async (checked: boolean) => {
    const newValue = checked ? 1 : 0;
    // The toggle is the owner's decision, whichever way it goes
    updateGeneralOption('enabled', newValue);
    updateGeneralOption('enabled_decided', 1);
    // Save immediately
    await saveSettings({ generalOptionsOverride: { enabled: newValue, enabled_decided: 1 } });
  };

  return (
    <div className="space-y-6 pf-layout-main pf-module-home bg-background text-foreground min-h-full flex flex-wrap justify-between content-center">
      {showNotActiveWarning && generalOptions.enabled === 0 && (
        <div className="w-full">
          <Notification
            type="warning"
            message={
              <span className="flex flex-wrap items-center gap-3">
                PixelFlow is not active — your site is not sending any events
                <Button.Root size="xsmall" onClick={() => handleToggle(true)} disabled={isSaving}>
                  Activate PixelFlow
                </Button.Root>
              </span>
            }
          />
        </div>
      )}
      <div className="flex items-center gap-3">
        <UI.TooltipRoot>
          <UI.TooltipTrigger asChild>
            <UI.Label.Root className="cursor-pointer" htmlFor="enablePixelflow">
              Activate PixelFlow
            </UI.Label.Root>
          </UI.TooltipTrigger>
          <UI.TooltipContent>
            Enable or disable the PixelFlow integration on your site
          </UI.TooltipContent>
        </UI.TooltipRoot>
        <UI.Switch.Root
          checked={generalOptions.enabled === 1}
          onCheckedChange={handleToggle}
          disabled={isSaving}
          id="enablePixelflow"
          variant={'green'}
        ></UI.Switch.Root>
      </div>
      {user && (
        <div>
          <Button.Root
            size="xsmall"
            variant="neutral"
            mode="stroke"
            onClick={onRegenerateScriptHandle}
            disabled={regenerateScriptLoading}
          >
            {regenerateScriptLoading ? 'Regenerating…' : 'Regenerate script'}
          </Button.Root>
        </div>
      )}
    </div>
  );
}
