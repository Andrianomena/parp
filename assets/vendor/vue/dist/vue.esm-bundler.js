/**
 * Bundled by jsDelivr using Rollup v4.62.2 and esbuild v0.28.1.
 * Original file: /npm/vue@3.5.42/dist/vue.esm-bundler.js
 *
 * Do NOT use SRI with dynamically generated files! More information: https://www.jsdelivr.com/using-sri-with-dynamic-files
 */
import*as d from"@vue/runtime-dom";import{registerRuntimeCompiler as l}from"@vue/runtime-dom";export*from"@vue/runtime-dom";import{compile as p}from"@vue/compiler-dom";import{isString as y,NOOP as s,genCacheKey as C,extend as E}from"@vue/shared";const u=Object.create(null);function m(o,r){if(!y(o))if(o.nodeType)o=o.innerHTML;else return s;const i=C(o,r),c=u[i];if(c)return c;if(o[0]==="#"){const e=document.querySelector(o);o=e?e.innerHTML:""}const n=E({hoistStatic:!0,onError:void 0,onWarn:s},r);!n.isCustomElement&&typeof customElements<"u"&&(n.isCustomElement=e=>!!customElements.get(e));const{code:f}=p(o,n),t=new Function("Vue",f)(d);return t._rc=!0,u[i]=t}l(m);export{m as compile};
