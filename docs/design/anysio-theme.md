# Anysio 设计主题（Theme Guide）

> 给 AI / 开发者看的设计规范。新系统要做得和 **Anysio PMS** 看起来是同一家人，就照这份文件来。
> 所有数值都取自 Anysio 当前代码（`main` 分支：`tailwind.config.js`、`resources/css/app.css`、`resources/views/components/**`，以及全站 class 使用频率统计）。
> 遇到这里没写到的情况，就用 **Tailwind 默认值**，并参照下面最接近的组件。

---

## 0. 一句话总结

浅灰底 + 白色卡片 + **Indigo（靛蓝）** 作为唯一品牌色。字体用 Figtree，组件用 Tailwind 默认色板，圆角偏大（卡片 `rounded-xl` / `rounded-2xl`），阴影很轻。状态颜色固定：绿 = 好，琥珀 = 待处理，红 / 玫红 = 有问题，蓝 = 当前进行中。**没有深色模式。**

---

## 1. 技术栈（新系统要用同一套）

| 项目 | 用什么 |
|---|---|
| CSS | **Tailwind CSS v3** + `@tailwindcss/forms` 插件 |
| 交互 | **Alpine.js v3**（加 `@alpinejs/collapse`）；不要引入 React / Vue 组件库 |
| 模板 | Laravel Blade 组件（`<x-form.primary-button>` 这类写法） |
| 字体 | **Figtree** 400 / 500 / 600，从 Bunny Fonts 加载 |
| 日期选择 | flatpickr（另加 monthSelect 插件） |
| 图标 | 内联 SVG，Heroicons 风格（outline，`stroke-width="2"`，常用尺寸 `w-4 h-4` / `w-5 h-5`） |
| 深色模式 | **无**，不要加 `dark:` 类 |

### tailwind.config.js（照抄）

```js
import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

export default {
    content: ['./resources/views/**/*.blade.php', './resources/js/**/*.js'],
    theme: {
        extend: {
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
            maxWidth: {
                page: '100%', // 页面、顶栏、导航共用宽度：大屏也铺满
            },
        },
    },
    plugins: [forms],
};
```

### 字体引入（放在 `<head>`）

```html
<link rel="preconnect" href="https://fonts.bunny.net">
<link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />
```

`<body class="font-sans antialiased">`

### 必加的全局 CSS

```css
[x-cloak] { display: none !important; }

@keyframes shake {
    0%, 100% { transform: translateX(0); }
    25% { transform: translateX(-8px); }
    75% { transform: translateX(8px); }
}
.animate-shake { animation: shake 0.2s ease-in-out 0s 2; }

.custom-scrollbar::-webkit-scrollbar { width: 6px; }
.custom-scrollbar::-webkit-scrollbar-track { background: #f1f1f1; }
.custom-scrollbar::-webkit-scrollbar-thumb { background: #e2e8f0; border-radius: 10px; }
.custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #cbd5e1; }
```

---

## 2. 色板

全部用 Tailwind 默认色板，**不定义自定义颜色**。

### 2.1 品牌色：Indigo

| 用途 | Class | Hex |
|---|---|---|
| 主按钮底色、选中项、勾选框 | `bg-indigo-600` / `text-indigo-600` | `#4f46e5` |
| 主按钮 hover / focus | `bg-indigo-700` | `#4338ca` |
| 主按钮 active | `bg-indigo-800` | `#3730a3` |
| 链接文字 | `text-indigo-600`，hover 用 `text-indigo-900` | `#4f46e5` → `#312e81` |
| 输入框 focus 边框 / ring | `focus:border-indigo-500 focus:ring-indigo-500` | `#6366f1` |
| 浅底高亮（选中行、标签、提示块） | `bg-indigo-50` + `text-indigo-700` + `border-indigo-100` | `#eef2ff` / `#4338ca` / `#e0e7ff` |
| 导航选中下划线 | `border-indigo-400` | `#818cf8` |
| 表格行 hover | `hover:!bg-indigo-50` | `#eef2ff` |

> Indigo 是**唯一**的品牌强调色。不要另外引入 blue、violet、purple 当主色。

### 2.2 中性色（灰）

Anysio 同时用了 `gray` 和 `slate`，分工如下：

| 用途 | Class |
|---|---|
| 页面背景 | `bg-gray-100`（layout 外层）或 `bg-gray-50`（页面内容区） |
| 卡片 / 表格 / 导航背景 | `bg-white` |
| 表头、次级区块背景 | `bg-gray-50` |
| **页面大标题、卡片标题、重要数字** | `text-slate-900` / `text-slate-800` |
| 正文 | `text-gray-700` / `text-gray-900` |
| 次要说明、表头文字 | `text-gray-500` |
| 占位、图标、弱提示 | `text-gray-400` |
| 卡片边框（很淡） | `border-gray-100`；Dashboard 卡片用 `border-slate-100` |
| 输入框边框、分隔线 | `border-gray-300` / `border-gray-200`、`divide-gray-200` |

规则：**标题用 slate，其他文字用 gray。**

### 2.3 状态色（语义色）

| 语义 | 徽章（badge）class | 文字色 | 用在 |
|---|---|---|---|
| 成功 / 已完成 | `bg-emerald-100 text-emerald-800 border border-emerald-200` | `text-emerald-600` | active、occupied、paid、completed、checked out |
| 待处理 / 警告 | `bg-amber-100 text-amber-800 border border-amber-200` | `text-amber-600` | pending、vacant、check out（进行中） |
| 问题 / 过期 | `bg-rose-100 text-rose-800 border border-rose-200` | `text-rose-600` | expired、maintenance、inactive |
| 当前 / 新的 | `bg-blue-100 text-blue-800 border border-blue-200` | `text-blue-700` | new、current、partial |
| 续约 | `bg-indigo-100 text-indigo-800 border border-indigo-200` | — | renew |
| 需要动作 | `bg-purple-100 text-purple-800 border border-purple-200` | — | pending action |
| 结束 / 作废 | `bg-gray-100 text-gray-800 border border-gray-200`（作废再加 `line-through`） | — | end、void |
| 默认 | `bg-slate-100 text-slate-800 border border-slate-200` | — | 其他 |
| 错误 / 删除 | 按钮用 `bg-red-600`；文字用 `text-red-600`；错误框用 `bg-red-50 border-red-200 text-red-700` | — | 表单错误、删除 |

把状态映射集中写在一个 helper 里（Anysio 用的是 `get_status_badge($status)`），不要在每个页面里各写一份。

---

## 3. 字体与文字层级

字体：Figtree。用得最多的字号是 `text-sm`（正文）和 `text-xs`（标签、徽章、按钮）。

| 层级 | Class |
|---|---|
| 页面标题（列表页） | `text-3xl font-bold text-slate-900 tracking-tight` |
| 页面标题（表单 / 详情页） | `text-2xl font-bold text-slate-900` |
| 页面副标题 | `mt-2 text-sm text-gray-500` |
| 区块标题（表单里的分组） | `text-xl font-semibold text-slate-800 mb-4` |
| 卡片标题（Dashboard） | `text-sm font-bold uppercase tracking-wider text-slate-900` |
| 弹窗标题 | `text-lg font-black text-slate-800` |
| 大数字（统计） | `text-3xl font-extrabold text-slate-900` |
| 正文 | `text-sm text-gray-700` |
| 表单 label | `block text-sm font-medium uppercase text-gray-700` |
| 表头 | `text-xs font-semibold uppercase tracking-wider text-gray-500` |
| 按钮文字 | `text-xs font-semibold uppercase tracking-widest` |
| 辅助提示 | `mt-2 text-xs italic text-gray-500` |

特点：**按钮、label、表头、徽章都用全大写（uppercase）+ 加宽字距**，这是 Anysio 很明显的风格。

---

## 4. 间距、圆角、阴影

| 项目 | 规范 |
|---|---|
| 页面外边距 | `py-12`（列表页）或 `p-6`（表单页）；内容容器 `max-w-page mx-auto px-4 sm:px-6 lg:px-8` |
| 表单页宽度 | `max-w-3xl mx-auto`（单栏表单居中） |
| 页面标题与内容之间 | `mb-8`（列表）/ `mb-6`（表单） |
| 卡片内边距 | `p-6`；卡片头部 `p-5` |
| 表格单元格 | `px-6 py-4` |
| 表单字段网格 | `grid grid-cols-1 md:grid-cols-2 gap-6` |
| 常用 gap | `gap-2` / `gap-3` / `gap-4` / `gap-6` |
| 圆角：按钮、输入框 | `rounded-md` |
| 圆角：小块、提示框 | `rounded-lg` |
| 圆角：卡片、表格容器 | `rounded-xl` |
| 圆角：Dashboard 卡片 | `rounded-2xl` |
| 圆角：确认弹窗 | `rounded-[2rem]`（很圆） |
| 圆角：徽章 | `rounded-full` |
| 阴影：输入框、次按钮 | `shadow-sm` |
| 阴影：列表页卡片 / 表格 | `shadow-lg` |
| 阴影：Dashboard 卡片 | `shadow-sm` |
| 阴影：弹窗 | `shadow-2xl` |
| 输入框高度 | 固定 `h-[38px]` |

---

## 5. 布局骨架

```
┌──────────────────────────────────────────────────────────────┐
│ 顶部导航 h-16 bg-white border-b border-gray-100              │
│ [Logo]  Dashboard  Properties  People ▾  Billing ▾ ...   🔔 名字 ▾ │
├──────────────────────────────────────────────────────────────┤
│ bg-gray-50 / bg-gray-100（整页背景）                          │
│                                                              │
│  页面标题 text-3xl                       [次按钮] [主按钮]    │
│  副标题 text-sm text-gray-500                                │
│                                                              │
│  ┌─ 白卡片 rounded-xl shadow-lg border-gray-100 ──────────┐   │
│  │ 搜索 / 筛选区  p-5 border-b                             │   │
│  │ 表格（表头 bg-gray-50）                                 │   │
│  │ 分页  px-6 py-4 border-t                                │   │
│  └────────────────────────────────────────────────────────┘   │
└──────────────────────────────────────────────────────────────┘
```

- **导航在顶部，不是侧边栏。** 横向菜单，用下拉分组（People、Billing、Operations、Administration）。在 `xl` 以下收成汉堡菜单。
- 导航项：激活时 `border-b-2 border-indigo-400 text-gray-900`；未激活时 `border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300`；文字统一 `text-sm font-medium`。
- 右上角依次是：What's New、帮助（Handbook）、通知铃、用户名下拉。
- 页面宽度铺满（`max-w-page` = 100%）。
- 浮动通知卡片放在右下角：`fixed bottom-4 right-4 z-[60] sm:w-[26rem] space-y-3`。

---

## 6. 组件（直接照抄）

### 6.1 主按钮

```html
<button type="submit"
  class="inline-flex items-center justify-center px-4 py-2 text-xs bg-indigo-600 hover:bg-indigo-700 focus:bg-indigo-700 active:bg-indigo-800 focus:ring-indigo-500 border border-transparent rounded-md font-semibold text-white uppercase tracking-widest focus:outline-none focus:ring-2 focus:ring-offset-2 transition ease-in-out duration-150 disabled:opacity-50 disabled:cursor-not-allowed">
  Save
</button>
```

- 小号：`px-3 py-1.5 text-xs`
- 危险操作：把 indigo 换成 red（`bg-red-600 hover:bg-red-700 active:bg-red-800 focus:ring-red-500`）
- 加载状态：按钮禁用，文字左边显示转圈：

```html
<svg class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" fill="none" viewBox="0 0 24 24">
  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
</svg>
```

提交按钮**一定要有 loading 状态**，防止重复提交（Anysio 所有提交按钮都有）。

### 6.2 次按钮

```html
<button type="button"
  class="inline-flex items-center justify-center px-4 py-2 bg-white border border-gray-300 rounded-md font-semibold text-xs text-gray-700 uppercase tracking-widest shadow-sm hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150 disabled:opacity-50 disabled:cursor-not-allowed">
  Cancel
</button>
```

### 6.3 文字链接 / 返回链接

```html
<a href="#" class="text-indigo-600 hover:text-indigo-900 text-sm font-medium flex items-center transition-colors">
  <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
  Back to List
</a>
```

### 6.4 表单字段

```html
<div>
  <label for="name" class="block uppercase font-medium text-sm text-gray-700 flex items-center gap-1.5 mb-1">
    Full Name <span class="text-red-500 ml-0.5">*</span>
  </label>
  <input id="name" name="name"
    class="h-[38px] w-full text-sm px-3 py-1.5 border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm disabled:bg-gray-50 disabled:text-gray-500 disabled:cursor-not-allowed">
  <p class="mt-2 text-xs text-gray-500 italic">Example: 01xxxxxxxxx</p>
  <ul class="mt-1 text-sm text-red-600 space-y-1"><li>The name field is required.</li></ul>
</div>
```

- Textarea：`w-full text-sm px-3 py-2 border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm`
- Checkbox：`h-4 w-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500`
- 下拉选择：**不用原生 `<select>`**，用 Alpine 做的可搜索下拉框。外框跟 input 一样（`h-[38px] border border-gray-300 rounded-md shadow-sm focus-within:border-indigo-500 focus-within:ring-1 focus-within:ring-indigo-500`）；选项面板用 `bg-white shadow-xl rounded-md border border-gray-200`；选项 hover 时 `bg-indigo-600 text-white`；已选中项 `bg-indigo-50 text-indigo-600 font-semibold`；多选的已选值显示成标签 `bg-indigo-50 text-indigo-700 text-xs font-medium px-2 py-0.5 rounded border border-indigo-100`。
- Label 旁可以放 info 图标（`w-4 h-4 text-gray-400 hover:text-gray-600`），悬停时出黑色 tooltip：`p-2 bg-gray-900 text-white text-xs rounded-md shadow-xl`。
- 灰底分组块（比如“登录邮箱”这一块）：`bg-gray-50 p-4 rounded-lg border border-gray-200`。

### 6.5 表单页结构

```html
<div class="bg-gray-50 min-h-screen p-6">
  <div class="max-w-3xl mx-auto">
    <div class="mb-6">
      <!-- 返回链接 -->
      <h1 class="text-2xl font-bold text-slate-900 mt-2">Create Tenant</h1>
    </div>
    <form>
      <div class="bg-white shadow-lg rounded-t-xl p-6">
        <!-- 错误汇总 -->
        <div role="alert" class="mb-6 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700">
          <p class="font-semibold">Please correct the following before saving:</p>
          <ul class="mt-2 list-disc pl-5"><li>...</li></ul>
        </div>
        <!-- 分组 -->
        <div class="mb-6 border-b border-gray-100 pb-6">
          <h2 class="text-xl font-semibold text-slate-800 mb-4">Tenant Details</h2>
          <div class="grid grid-cols-1 md:grid-cols-2 gap-6"> ...字段... </div>
        </div>
      </div>
      <!-- 底部固定操作栏 -->
      <div class="sticky bottom-0 z-20 flex flex-wrap justify-end gap-2 rounded-b-xl border-t border-gray-100 bg-white px-6 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] shadow-lg">
        <a href="#" class="bg-white hover:bg-gray-50 text-slate-900 font-bold py-2 px-6 rounded-lg shadow border border-gray-200 transition">Cancel</a>
        <!-- 主按钮，加 py-2 px-6 -->
      </div>
    </form>
  </div>
</div>
```

表单的保存 / 取消按钮放在**底部 sticky 栏的右侧**。

### 6.6 列表页（标题 + 卡片 + 表格）

```html
<div class="py-12 bg-gray-50 min-h-screen font-sans">
  <div class="max-w-page mx-auto px-4 sm:px-6 lg:px-8">
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-8">
      <div>
        <h1 class="text-3xl font-bold text-slate-900 tracking-tight">Tenants</h1>
        <p class="mt-2 text-sm text-gray-500">Manage and organize your tenant directory.</p>
      </div>
      <div class="flex-shrink-0 flex items-center gap-3"><!-- 次按钮 + 主按钮(带 + 图标) --></div>
    </div>

    <div class="bg-white rounded-xl shadow-lg overflow-hidden border border-gray-100">
      <div class="p-5 border-b border-gray-100 bg-white"><!-- 搜索，靠右 --></div>
      <div class="overflow-x-auto">
        <table class="table-auto w-full min-w-[1200px] divide-y divide-gray-200 text-left">
          <thead class="bg-gray-50">
            <tr>
              <th class="px-6 py-4 text-xs font-semibold text-gray-500 uppercase tracking-wider">Name</th>
              <th class="px-6 py-4 text-center text-xs font-semibold text-gray-500 uppercase tracking-wider">Actions</th>
            </tr>
          </thead>
          <tbody class="bg-white divide-y divide-gray-200">
            <tr class="hover:!bg-indigo-50 transition-colors cursor-pointer group duration-150">
              <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-slate-900">Ali</td>
              ...
            </tr>
          </tbody>
        </table>
      </div>
      <div class="bg-white px-6 py-4 border-t border-gray-100"><!-- 分页 --></div>
    </div>
  </div>
</div>
```

- **整行可点击**，点了进详情页；hover 时整行变 indigo-50。
- 可排序的表头：文字 `text-gray-700 hover:text-indigo-600`；当前排序的箭头用 `text-indigo-600`；未排序时显示 `text-gray-300` 的双箭头图标。
- 表格设 `min-w-[1200px]`，外层 `overflow-x-auto`，手机上横向滚动。

### 6.7 空状态

```html
<div class="text-center py-20 bg-white">
  <div class="inline-flex items-center justify-center w-16 h-16 bg-gray-100 rounded-full mb-4">
    <svg class="w-8 h-8 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0a2 2 0 01-2 2H6a2 2 0 01-2-2m16 0l-8 4-8-4"/></svg>
  </div>
  <h3 class="text-lg font-medium text-slate-900">No records found</h3>
  <p class="mt-1 text-gray-500">Try adjusting your search or filters.</p>
</div>
```

Dashboard 上的空区块用一行小提示，不用大面积空状态：
`flex items-center gap-2 rounded-xl border border-slate-100 bg-slate-50 px-4 py-3 text-sm font-medium text-slate-500`，前面放一个 `text-emerald-500` 的勾勾图标。

### 6.8 Dashboard 卡片 / 统计卡

```html
<div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-100">
  <div class="flex justify-between items-center mb-6">
    <h4 class="font-bold text-slate-900 uppercase tracking-wider text-sm">Units</h4>
    <button class="text-sm px-2 py-1 bg-slate-100 hover:bg-slate-200 rounded font-bold text-slate-600 transition">View Chart</button>
  </div>
  <span class="text-sm text-slate-400">Total Count</span>
  <h3 class="text-3xl font-extrabold text-slate-900">128</h3>
  <div class="grid grid-cols-2 gap-4 mt-2">
    <div class="border-t pt-3">
      <span class="text-sm uppercase font-bold text-amber-500">Vacant</span>
      <p class="text-lg font-bold text-amber-600">12</p>
    </div>
    <div class="border-t pt-3">
      <span class="text-sm uppercase font-bold text-emerald-500">Occupied</span>
      <p class="text-lg font-bold text-emerald-600">110</p>
    </div>
  </div>
</div>
```

Dashboard 布局：左边 2/3 放列表，右边 1/3 放图表和统计卡，`gap-6`。图表用 ApexCharts。

### 6.9 状态徽章

```html
<span class="px-2.5 py-0.5 rounded-full text-xs font-bold uppercase bg-emerald-100 text-emerald-800 border border-emerald-200">Paid</span>
```

再小一号（放在名字旁边的标记，比如“Verified”）：
`inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800`

### 6.10 提示条（Alert / Flash）

```html
<div class="bg-emerald-50 border-emerald-400 text-emerald-800 border-l-4 p-4 rounded-r-lg shadow-md mb-6 flex items-start space-x-3">
  <svg class="w-6 h-6 flex-shrink-0">…</svg>
  <div class="flex-1"><p class="font-bold text-sm leading-tight">Saved.</p></div>
  <button class="text-current opacity-50 hover:opacity-100">✕</button>
</div>
```

颜色：success 用 emerald，error 用 red，info 用 blue，warning 用 amber（底色都是 `-50`，左边框都是 `-400`，文字都是 `-800`）。5 秒后自动消失。

### 6.11 弹窗

**普通弹窗：** 遮罩用 `bg-gray-500 opacity-75`，白色面板，默认宽度 `sm:max-w-2xl`，按 Esc 或点遮罩关闭。

**确认 / 操作弹窗（较新的风格，新系统优先用这个）：**

```html
<div class="fixed inset-0 z-[120] flex items-center justify-center p-4 sm:p-6">
  <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm"></div>
  <div class="relative bg-white rounded-[2rem] shadow-2xl w-full sm:max-w-md overflow-hidden z-10">
    <div class="px-6 pt-6 pb-4 bg-gray-50/50 rounded-t-[2rem] border-b border-gray-100 flex items-center justify-between">
      <h3 class="text-lg font-black text-slate-800">Are you sure?</h3>
      <button class="text-gray-400 hover:text-rose-500 transition-colors text-2xl font-light">&times;</button>
    </div>
    <div class="bg-white rounded-b-[2rem] p-6">…</div>
  </div>
</div>
```

- 遮罩用 **模糊 + 深 slate**：`bg-slate-900/60 backdrop-blur-sm`
- 进场动画：`transition ease-out duration-300`，从 `opacity-0 scale-95` 到 `opacity-100 scale-100`
- 点遮罩**不关闭**，而是让弹窗抖一下（`animate-shake`，并临时加 `border-2 border-indigo-500`），防止用户误关
- 弹窗打开时给 body 加 `overflow-y-hidden`

### 6.12 下拉菜单

```html
<div class="absolute z-50 mt-2 w-48 rounded-md shadow-lg">
  <div class="rounded-md ring-1 ring-black ring-opacity-5 py-1 bg-white">
    <a class="block w-full px-4 py-2 text-start text-sm leading-5 text-gray-700 hover:bg-gray-100 focus:outline-none focus:bg-gray-100 transition duration-150 ease-in-out">Profile</a>
    <div class="border-t border-gray-100"></div>
    …
  </div>
</div>
```

展开的子菜单：`bg-gray-50 border-l-4 border-indigo-400`，子项 `pl-8 py-2 text-xs`。
动画：进场 `transition ease-out duration-200 opacity-0 scale-95 → opacity-100 scale-100`。

### 6.13 富文本 / 说明文章（Markdown 渲染内容）

```css
.prose-anysio { color: #1f2937; font-size: 0.9375rem; line-height: 1.7; }
.prose-anysio h2 { margin-top: 2rem; font-size: 1.25rem; font-weight: 600; color: #111827; }
.prose-anysio a { color: #4f46e5; text-decoration: underline; text-underline-offset: 2px; }
.prose-anysio a:hover { color: #3730a3; }
.prose-anysio blockquote { border-left: 3px solid #c7d2fe; background: #eef2ff; padding: .5rem .9rem; border-radius: 0 .375rem .375rem 0; color: #3730a3; }
.prose-anysio code { background: #f3f4f6; border-radius: .25rem; padding: .1rem .3rem; font-size: .85em; }
.prose-anysio img { max-width: 100%; border: 1px solid #e5e7eb; border-radius: .5rem; }
.prose-anysio th, .prose-anysio td { border: 1px solid #e5e7eb; padding: .4rem .7rem; }
.prose-anysio th { background: #f9fafb; font-weight: 600; }
```

### 6.14 打印 / PDF 文档（发票、收据）

文档里的表格用内联样式，这样打印和导出 PDF 都不会走样：
- 行分隔线：`border-bottom: 1px solid #e2e8f0`
- 单元格：`padding: 12px 15px`
- 主要文字 `#0f172a`（slate-900），次要文字 `#475569`（slate-600），空数据提示 `#94a3b8` 斜体
- 金额右对齐，格式写成 `RM 1,234.00`

---

## 7. 动效

| 场景 | 写法 |
|---|---|
| 一般的颜色变化 | `transition ease-in-out duration-150` |
| 下拉菜单出现 | `duration-200`，从 `opacity-0 scale-95` 开始 |
| 弹窗出现 | `duration-300`，从 `opacity-0 scale-95` 开始 |
| 表格行 hover | `transition-colors duration-150` |
| 箭头旋转 | `transition-transform duration-200 rotate-180` |
| 误点遮罩 | `animate-shake` |
| 用户设了“减少动画” | 用 `@media (prefers-reduced-motion: no-preference)` 包住装饰性动画 |

---

## 8. 文案与格式约定

- 界面语言：英文。按钮写动作：“Add New Tenant”、“Save”、“Back to List”。
- 日期：显示用 `dd/mm/yyyy`；系统内部和存储用 `yyyy-mm-dd`。
- 货币：`RM` + 两位小数。
- 必填字段：label 后面加红色 `*`。
- 列表页副标题用一句话说明这个页面是干什么的。

---

## 9. 要做 / 不要做

**要做**
- 用 indigo-600 当唯一的主色；所有 focus ring 都用 indigo-500。
- 页面背景用灰，内容放白卡片。
- 按钮、label、表头、徽章都用 uppercase。
- 提交按钮都要有 loading 转圈和 disabled 状态。
- 状态颜色集中写在一个 helper 里，按第 2.3 节的表映射。
- 手机上表格横向滚动；表单从 `md:grid-cols-2` 退回单栏。
- 图标用内联 SVG（Heroicons outline 风格）。

**不要做**
- 不要加深色模式，不要用 `dark:`。
- 不要引入别的组件库（Bootstrap、MUI、shadcn 等），也不要换字体。
- 不要用原生 `<select>`，要用可搜索的 Alpine 下拉。
- 不要把 blue / purple 当主按钮颜色。
- 不要用很重的阴影或渐变背景（弹窗的 `shadow-2xl` 除外）。
- 不要做侧边栏导航；Anysio 用的是顶部横向导航。

---

## 10. 现有代码里的不一致（新系统统一成右边的写法）

| Anysio 里混用的写法 | 新系统统一用 |
|---|---|
| 标题有时用 `text-gray-900`，有时用 `text-slate-900` | 标题一律 `text-slate-900` |
| 状态绿色有 `green-*` 也有 `emerald-*`，红色有 `red-*` 也有 `rose-*` | 状态用 `emerald` / `amber` / `rose` / `blue`；`red` 只留给错误和删除 |
| 发票徽章 unpaid 用 `yellow-*` | 改用 `amber-*` |
| 两种弹窗风格（旧：灰遮罩 + 普通圆角；新：模糊遮罩 + `rounded-[2rem]`） | 用新风格 |
| 危险按钮 hover 有时变浅（`red-500`），有时变深（`red-700`） | hover 一律变深（`red-700`） |
