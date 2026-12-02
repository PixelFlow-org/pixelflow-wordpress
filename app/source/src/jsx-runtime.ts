/**
 * @fileoverview JSX runtime over React.createElement
 * @description The production build loads React from WordPress, which ships React 18 (and, on
 * WordPress before 6.6, no `react-jsx-runtime` script). React 19's own JSX runtime stamps elements
 * with a symbol React 18 rejects, so the build aliases `react/jsx-runtime` and
 * `react/jsx-dev-runtime` (including the ones the precompiled @pixelflow-org packages import) to
 * this module. `react` here is the external `React` global in the build and the real package
 * under test.
 */
import { createElement, Fragment } from 'react';
import type { ElementType, Key, ReactElement, ReactNode } from 'react';

type JsxProps = { children?: ReactNode; [prop: string]: unknown };

function create(
  type: ElementType,
  props: JsxProps,
  key: Key | undefined,
  isStatic: boolean
): ReactElement {
  const { children, ...rest } = props;
  const config: JsxProps = key === undefined ? rest : { ...rest, key };

  if (children === undefined) {
    return createElement(type, config);
  }
  // Static children (jsxs) are never reordered, so they go in as props; a dynamic child is passed
  // as an argument so React's development key check still sees it.
  return isStatic
    ? createElement(type, { ...config, children })
    : createElement(type, config, children);
}

export function jsx(type: ElementType, props: JsxProps, key?: Key): ReactElement {
  return create(type, props, key, false);
}

export function jsxs(type: ElementType, props: JsxProps, key?: Key): ReactElement {
  return create(type, props, key, true);
}

export function jsxDEV(
  type: ElementType,
  props: JsxProps,
  key?: Key,
  isStatic?: boolean
): ReactElement {
  return create(type, props, key, isStatic === true);
}

export { Fragment };
