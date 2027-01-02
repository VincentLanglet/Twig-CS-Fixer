# Rules & Standard

## Rules

### Fixable

- **BlankEOFRule**:

  Ensures that files ends with one blank line.

- **BlockNameSpacingRule**:

  Ensures there is one space before and after block names.

- **CompactHashRule**:

  Ensures that hash key are not omitted. Options are:
    - `compact`: hash key must be omitted if it is the same as the variable name.

- **CompactTernaryRule**:

  Ensures that ternary operators with an empty string as their else branch omit it.

  For example `a ? b` instead of `a ? b : ''`.

- **ComponentDynamicAttributeRule**:

  Ensures that dynamic attributes of [Twig components](https://symfony.com/bundles/ux-twig-component/current/index.html)
  use the `{{ }}` syntax.

  For example, `<twig:Button disabled="{{ isDisabled }}" />` instead of `<twig:Button :disabled="isDisabled" />`.

  Attributes that cannot be safely rewritten are ignored: an empty value, or a value containing `}}` or a comment.
  The `:disabled` shorthand is ignored too.

- **DelimiterSpacingRule** (Configurable):

  Ensures there is one space before `}}`, `%}`, `#}` and `##}`, and after `{{`, `{%`, `{#` and `{##`
  if the content is non-empty. Options are:
    - `skipIfNewLine`: ignore the spacing check if there is a new line (default true).

- **EmptyLinesRule**:

  Ensures that 2 empty lines do not follow each other.

- **EndBlockNameRule** (Configurable):

  Ensures that end block or end macro has a name. Options are:
    - `blocks`: list of the block to apply this rule to (default 'block' and 'macro').

- **HashQuoteRule** (Configurable): 

  Ensures that hash key are not unnecessarily quoted. Options are:
    - `useQuote`: hash key must be preferred quoted (default false).

- **IncludeFunctionRule**:

  Ensures that include function is used instead of include tag.
  Twig removes the new line following a `%}` but not a `}}`, so the rendered output keeps this new line after the fix.

- **IndentRule** (Configurable):

  Ensures that files are indented with spaces (or tabs). Options are:
    - `spaceRatio`: how many spaces replace a tab (default 4).
    - `useTab`: indentation must be done with tab (default false).

- **NamedArgumentSeparatorRule**:

  Ensures named arguments use `:` syntax instead of `=` (For `twig/twig >= 3.12.0`).

- **NamedArgumentSpacingRule**:

  Ensures named arguments use no space around `=` and no space before/one space after `:`.

- **OperatorNameSpacingRule**:

  Ensures there is no consecutive spaces inside operator names.

- **OperatorSpacingRule**: (Configurable):

  Ensures there is no space before and after ':', '..' and '?.', and 
  there is one space before and after other non-unary and non-ternary operators. Options are:
    - `beforeOverride`: used to override the space before check for specific operators.
    - `afterOverride`: used to override the space after check for specific operators.

- **PunctuationSpacingRule** (Configurable):

  Ensures there is no space before and after a punctuation except for `:` and `,`. Options are:
    - `beforeOverride`: used to override the space before check for specific punctuations.
    - `afterOverride`: used to override the space after check for specific punctuations.

- **SingleQuoteRule** (Configurable):

  Ensures that strings use single quotes when possible. Options are:
    - `skipStringContainingSingleQuote`: ignore double-quoted strings that contains single-quotes (default true).

- **TernaryOperatorSpacingRule**:

  Ensures there is one space before and after ternary operators.

- **TrailingCommaMultiLineRule** (Configurable):

  Ensures that multi-line arrays, objects and argument lists have a trailing comma. Options are:
    - `useTrailingComma`: trailing comma must be used (default true).

- **TrailingCommaSingleLineRule**: 

  Ensures that single-line arrays, objects and argument lists do not have a trailing comma.

- **TrailingSpaceRule**:

  Ensures that files have no trailing spaces.

- **UnaryOperatorSpacingRule**:

  Ensures there is one space after `not` and no space after others unary operators.

### Non-fixable

To use these rules, you have to [allow non-fixable rules](configuration.md#non-fixable-rules) on your ruleset.

- **DirectoryNameRule** (Configurable):

  Ensures that directory name uses snake_case. Options are:
    - `case`: preferred case to use (default snake_case).
    - `baseDirectory`: used to restrict the check for directories inside this one.
    - `ignoredSubDirectories`: specific sub-directories to ignore.
    - `optionalPrefix`: allow to prefix directory name by this prefix.

- **FileExtensionRule**:

  Ensures that file name uses two extensions (e.g. index.html.twig).

- **FileNameRule** (Configurable):

  Ensures that file name uses snake_case. Options are:
    - `case`: preferred case to use (default snake_case).
    - `baseDirectory`: used to restrict the check for files inside this directory.
    - `ignoredSubDirectories`: specific sub-directories to ignore.
    - `optionalPrefix`: allow to prefix file name by this prefix.

- **NamedArgumentNameRule**:

  Ensures named arguments uses snake_case. Options are:
    - `case`: preferred case to use (default snake_case).

- **VariableNameRule** (Configurable):

  Ensures that variable name uses snake_case. Options are:
    - `case`: preferred case to use (default snake_case).
    - `optionalPrefix`: allow to prefix directory name by this prefix.

### Node-based rules

A few rules are based on the Twig Node and NodeVisitor logic. Because they are
different from the default token based rules, these rules have some limitations:
- they cannot be fixable.
- they can only report the line with the error but not the token position.

Still, these rules can be useful for some static analysis.
All of them can be found in `src/Rules/Node` folder.

- **ForbiddenBlockRule** (Configurable):

  Ensures some blocks are not used. Options are:
    - `blocks`: the name of the forbidden blocks.

  The `verbatim` block cannot be forbidden, since Twig handles it before parsing the template.

- **ForbiddenFilterRule** (Configurable):

  Ensures some filters are not used. Options are:
    - `filter`: the name of the forbidden filters.

- **ForbiddenFunctionRule** (Configurable):

  Ensures some functions are not used. Options are:
    - `function`: the name of the forbidden functions.

- **ValidConstantFunctionRule**:

  Ensures constant function is used on defined constant strings.

### Configurable rules

Some rules are configurable, those rule are implementing `\TwigCsFixer\Rules\ConfigurableRuleInterface`.

The easiest way to see how to configure such rules is to look at the `__construct()` definition
of those rules. For instance:
```php
new TwigCsFixer\Rules\Punctuation\PunctuationSpacingRule(
    ['}' => 1],
    ['{' => 1],
);

new TwigCsFixer\Rules\Whitespace\IndentRule(3);
```

## Standards

### Twig

- DelimiterSpacingRule
- NamedArgumentNameRule
- NamedArgumentSeparatorRule
- NamedArgumentSpacingRule
- OperatorNameSpacingRule
- OperatorSpacingRule
- PunctuationSpacingRule
- TernaryOperatorSpacingRule
- UnaryOperatorSpacingRule
- VariableNameRule

### TwigCsFixer

- Twig
- BlankEOFRule
- BlockNameSpacingRule
- CompactHashRule
- EmptyLinesRule
- HashQuoteRule
- IncludeFunctionRule
- IndentRule
- SingleQuoteRule
- TrailingCommaMultiLineRule
- TrailingCommaSingleLineRule
- TrailingSpaceRule

### Symfony

- Twig
- DirectoryNameRule
- FileNameRule
- FileExtensionRule
