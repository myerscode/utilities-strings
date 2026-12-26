<?php

namespace Myerscode\Utilities\Strings;

use InvalidArgumentException;
use Stringable;
use Transliterator;

use function mb_strlen;
use function mb_substr;

/**
 * Class Utility
 *
 * @package Myerscode\Utilities\Strings
 */
class Utility implements Stringable
{
    /**
     * The string encoding
     */
    private string $encoding;

    /**
     * The cached string length, reset when the encoding changes
     */
    private ?int $length = null;

    /**
     * Utility constructor.
     */
    public function __construct(protected readonly string|Stringable|Utility $string = '', ?string $encoding = null)
    {
        $this->setEncoding($encoding ?: mb_internal_encoding());
    }

    /**
     * Return the value when casting to string
     */
    public function __toString(): string
    {
        return (string) $this->value();
    }

    /**
     * Create a new instance of the string utility
     */
    public static function make(string|Stringable|Utility $string, ?string $encoding = null): Utility
    {
        return new Utility($string, $encoding);
    }

    /**
     * Get the remainder of the string after the first occurrence of a given value
     */
    public function after(string $search): Utility
    {
        if ($search === '') {
            return static::make($this->string, $this->encoding);
        }

        $position = mb_strpos($this->string, $search, 0, $this->encoding);

        if ($position === false) {
            return static::make('', $this->encoding);
        }

        return static::make(mb_substr($this->string, $position + mb_strlen($search, $this->encoding), null, $this->encoding), $this->encoding);
    }

    /**
     * Get the remainder of the string after the last occurrence of a given value
     */
    public function afterLast(string $search): Utility
    {
        if ($search === '') {
            return static::make($this->string, $this->encoding);
        }

        $position = mb_strrpos($this->string, $search, 0, $this->encoding);

        if ($position === false) {
            return static::make('', $this->encoding);
        }

        return static::make(mb_substr($this->string, $position + mb_strlen($search, $this->encoding), null, $this->encoding), $this->encoding);
    }

    /**
     * Append the string with a given value
     */
    public function append(string $postfix): Utility
    {
        return static::make($this->string . static::make($postfix, $this->encoding), $this->encoding);
    }

    /**
     * Transliterate the string to ASCII, e.g. "Café" becomes "Cafe".
     *
     * Uses the intl Transliterator when it is installed, which also covers non-Latin scripts.
     * Otherwise falls back to iconv, which only handles Latin accents reliably.
     */
    public function ascii(): Utility
    {
        $converted = mb_convert_encoding((string) $this->string, 'UTF-8', $this->encoding);
        $string = is_string($converted) ? $converted : (string) $this->string;

        $result = $this->transliterator()?->transliterate($string);

        if (!is_string($result)) {
            // htmlentities maps accents to named entities, so they fold to a base letter on every iconv implementation
            $result = htmlentities($string, ENT_QUOTES, 'UTF-8');
            $result = (string) preg_replace('#&([a-z]{1,2})(?:acute|cedil|circ|grave|lig|orn|ring|slash|th|tilde|uml);#i', '$1', $result);
            $result = (string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', html_entity_decode($result, ENT_QUOTES, 'UTF-8'));
        }

        return static::make($result, $this->encoding);
    }

    /**
     * Get the character at a specific index
     */
    public function at(int $position): Utility
    {
        if ($position < 0) {
            return static::make('', $this->encoding);
        }

        return $this->substring($position, 1);
    }

    /**
     * Get the portion of the string before the first occurrence of a given value
     */
    public function before(string $search): Utility
    {
        if ($search === '') {
            return static::make($this->string, $this->encoding);
        }

        $position = mb_strpos($this->string, $search, 0, $this->encoding);

        if ($position === false) {
            return static::make('', $this->encoding);
        }

        return static::make(mb_substr($this->string, 0, $position, $this->encoding), $this->encoding);
    }

    /**
     * Get the portion of the string before the last occurrence of a given value
     */
    public function beforeLast(string $search): Utility
    {
        if ($search === '') {
            return static::make($this->string, $this->encoding);
        }

        $position = mb_strrpos($this->string, $search, 0, $this->encoding);

        if ($position === false) {
            return static::make('', $this->encoding);
        }

        return static::make(mb_substr($this->string, 0, $position, $this->encoding), $this->encoding);
    }

    /**
     * Does string start with a given value(s).
     * You can pass a single string or an array of strings to look check for.
     *
     * @param array<string>|string|Utility $begins
     */
    public function beginsWith(array|string|Utility $begins, bool $caseSensitive = false): bool
    {
        if (empty($begins)) {
            return false;
        }

        $parameters = $this->parameters($begins);

        foreach ($parameters as $parameter) {
            $needle = (string) $parameter;
            $haystack = (string) $this->string;
            if (!$caseSensitive) {
                $needle = mb_strtolower($needle, $this->encoding);
                $haystack = mb_strtolower($haystack, $this->encoding);
            }

            if (mb_substr($haystack, 0, mb_strlen($needle, $this->encoding), $this->encoding) === $needle) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get the portion of the string between two given values
     */
    public function between(string $from, string $to): Utility
    {
        if ($from === '' || $to === '') {
            return static::make($this->string, $this->encoding);
        }

        return $this->after($from)->before($to);
    }

    /**
     * Get the string as an array of its individual characters
     *
     * @return array<string>
     */
    public function chars(): array
    {
        return mb_str_split($this->string, 1, $this->encoding);
    }

    /**
     * Remove tags and trim the string.
     *
     * This uses strip_tags and is NOT an XSS defence: attributes, allowed tags and malformed
     * markup are not sanitised. Escape output or use an HTML sanitiser for untrusted input.
     */
    public function clean(?string $allowedTags = null): Utility
    {
        $string = strip_tags(trim($this->string), $allowedTags);

        return static::make($string, $this->encoding);
    }

    /**
     * Check if the string contains a given value
     */
    public function contains(string $needle, int $offset = 0): bool
    {
        if ($needle === '') {
            return false;
        }

        if ($offset > $this->length()) {
            return false;
        }

        return str_contains($this->haystack($offset), $needle);
    }

    /**
     * Check if a string contains all the given values
     *
     * @param array<string>|string|Utility $contains
     */
    public function containsAll(array|string|Utility $contains, int $offset = 0): bool
    {
        if (empty($contains)) {
            return false;
        }

        $parameters = $this->parameters($contains);

        if ($offset > $this->length()) {
            return false;
        }

        $haystack = $this->haystack($offset);

        return array_all($parameters, fn (\Myerscode\Utilities\Strings\Utility $needle): bool => str_contains($haystack, (string) $needle->value()));
    }

    /**
     * Check if a string contains any of the given values
     *
     * @param array<string>|string|Utility $contains
     */
    public function containsAny(array|string|Utility $contains, int $offset = 0): bool
    {
        if (empty($contains)) {
            return false;
        }

        $parameters = $this->parameters($contains);

        if ($offset > $this->length()) {
            return false;
        }

        $haystack = $this->haystack($offset);

        return array_any($parameters, fn (\Myerscode\Utilities\Strings\Utility $needle): bool => str_contains($haystack, (string) $needle->value()));
    }

    /**
     * Get the strings encoding
     */
    public function encoding(): string
    {
        return $this->encoding;
    }

    /**
     * Does string end with a given value(s).
     * You can pass a single string or an array of strings to look check for.
     *
     * @param array<string>|string|Utility $ends
     */
    public function endsWith(array|string|Utility $ends, bool $caseSensitive = false): bool
    {
        if (empty($ends)) {
            return false;
        }

        $parameters = $this->parameters($ends);

        foreach ($parameters as $parameter) {
            $needle = (string) $parameter;
            $haystack = (string) $this->string;
            if (!$caseSensitive) {
                $needle = mb_strtolower($needle, $this->encoding);
                $haystack = mb_strtolower($haystack, $this->encoding);
            }

            $needleLength = mb_strlen($needle, $this->encoding);
            $offset = mb_strlen($haystack, $this->encoding) - $needleLength;

            if ($offset >= 0 && mb_substr($haystack, $offset, null, $this->encoding) === $needle) {
                return true;
            }
        }

        return false;
    }

    /**
     * Ensure the string starts with a given value
     */
    public function ensureBeginsWith(string|Utility $ensure): Utility
    {
        if (!$this->beginsWith($ensure)) {
            return $this->prepend($ensure);
        }

        return $this;
    }

    /**
     * Ensure the string ends with a given value
     */
    public function ensureEndsWith(string|Utility $ensure): Utility
    {
        if (!$this->endsWith($ensure)) {
            return $this->append($ensure);
        }

        return $this;
    }

    /**
     * Compare with another string and see if they match
     */
    public function equals(string|Stringable|Utility $compareTo): bool
    {
        return (string) $this->string === (string) $compareTo;
    }

    /**
     * Extract the first occurrence of a phrase (case-insensitive) with the given number of characters
     * of context either side, adding an omission where the string was cut.
     * Returns an empty string when the phrase is not found.
     */
    public function excerpt(string $phrase, int $radius = 100, string $omission = '...'): Utility
    {
        $position = $phrase === '' ? false : mb_stripos($this->string, $phrase, 0, $this->encoding);

        if ($position === false) {
            return static::make('', $this->encoding);
        }

        $radius = max($radius, 0);
        $start = max($position - $radius, 0);
        $end = $position + mb_strlen($phrase, $this->encoding);

        $before = ltrim(mb_substr($this->string, $start, $position - $start, $this->encoding));
        $match = mb_substr($this->string, $position, $end - $position, $this->encoding);
        $after = rtrim(mb_substr($this->string, $end, $radius, $this->encoding));

        $prefix = $start > 0 ? $omission : '';
        $suffix = $end + $radius < $this->length() ? $omission : '';

        return static::make($prefix . $before . $match . $after . $suffix, $this->encoding);
    }

    /**
     * Explode the string on a given delimiter
     *
     * @return array<string>
     */
    public function explode(string $delimiter, int $limit = PHP_INT_MAX): array
    {
        if ($delimiter === '') {
            return [];
        }

        return array_values(array_filter(array_map(trim(...), explode($delimiter, (string) $this->string, $limit)), fn (string $part): bool => $part !== ''));
    }

    /**
     * Get the first x characters from the string
     */
    public function first(int $count): Utility
    {
        if ($count < 0) {
            return static::make('', $this->encoding);
        }

        return $this->substring(0, $count);
    }

    /**
     * Inserts the given values into the chronological placeholders
     *
     * @param array<string|Stringable> $replacements
     */
    public function format(array $replacements = []): Utility
    {
        $string = $this->string;

        foreach ($replacements as $index => $value) {
            $string = str_replace('{' . $index . '}', (string) $value, $string);
        }

        return static::make($string, $this->encoding);
    }

    /**
     * Does a string to only contain letters
     */
    public function isAlpha(): bool
    {
        return (bool) preg_match('#^[\p{L}\s]*$#u', (string) $this->string);
    }

    /**
     * Does the string only contain letters and numbers
     */
    public function isAlphaNumeric(): bool
    {
        return (bool) preg_match('#^[\p{L}\p{N}\s]*$#u', (string) $this->string);
    }

    /**
     * Does the string only contain 7-bit ASCII characters
     */
    public function isAscii(): bool
    {
        return mb_check_encoding($this->string, 'ASCII');
    }

    /**
     * Is the string in a valid email format
     */
    public function isEmail(): bool
    {
        return filter_var($this->string, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * Check if the string is empty
     */
    public function isEmpty(): bool
    {
        return $this->string === '';
    }

    /**
     * Check if a given value can be perceived as false.
     * Will only return false if the value "looks false-y" by being a value of "false", "0", "no", "off", ""
     */
    public function isFalse(): bool
    {
        return (
            $this->string == ''
            || (false === filter_var($this->string, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE))
        );
    }

    /**
     * Is the string valid json
     */
    public function isJson(): bool
    {
        return json_validate($this->string);
    }

    /**
     * Is the string lowercase, containing at least one cased letter and no uppercase letters
     */
    public function isLower(): bool
    {
        $string = (string) $this->string;

        return mb_strtolower($string, $this->encoding) === $string && mb_strtoupper($string, $this->encoding) !== $string;
    }

    /**
     * Check if the string is not empty
     */
    public function isNotEmpty(): bool
    {
        return !$this->isEmpty();
    }

    /**
     * Does the string only contain numbers
     */
    public function isNumeric(): bool
    {
        return $this->string !== '' && preg_match('#^\p{N}*$#u', (string) $this->string) === 1;
    }

    /**
     * Check if a given value can be perceived as true
     * Will on return true if the value "looks true-y"
     * "true", "1", "yes", "on", "ok"
     */
    public function isTrue(): bool
    {
        return (
            $this->string == 'ok'
            || (true === filter_var($this->string, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE))
        );
    }

    /**
     * Is the string uppercase, containing at least one cased letter and no lowercase letters
     */
    public function isUpper(): bool
    {
        $string = (string) $this->string;

        return mb_strtoupper($string, $this->encoding) === $string && mb_strtolower($string, $this->encoding) !== $string;
    }

    /**
     * Is the string in a valid URL format.
     * An optional list of allowed schemes (e.g. ['http', 'https']) can be given to restrict what is considered valid.
     *
     * @param array<string> $protocols
     */
    public function isUrl(array $protocols = []): bool
    {
        if (filter_var($this->string, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        if ($protocols === []) {
            return true;
        }

        $scheme = mb_strtolower((string) parse_url($this->string, PHP_URL_SCHEME), $this->encoding);

        return in_array($scheme, array_map(fn (string $protocol): string => mb_strtolower($protocol, $this->encoding), $protocols), true);
    }

    /**
     * Is the string a valid UUID in the 8-4-4-4-12 hexadecimal format
     */
    public function isUuid(): bool
    {
        return preg_match('/^[\da-f]{8}-[\da-f]{4}-[\da-f]{4}-[\da-f]{4}-[\da-f]{12}$/iD', (string) $this->string) === 1;
    }

    /**
     * Get the last x characters from the string
     */
    public function last(int $count): Utility
    {
        if ($count <= 0) {
            return static::make('', $this->encoding);
        }

        if ($count >= $this->length()) {
            return static::make($this->string, $this->encoding);
        }

        return static::make(mb_substr($this->string, -$count, null, $this->encoding), $this->encoding);
    }

    /**
     * Convert the first character of the string to lowercase
     */
    public function lcfirst(): Utility
    {
        return static::make(mb_lcfirst($this->string, $this->encoding), $this->encoding);
    }

    /**
     * The length of the string.
     */
    public function length(): int
    {
        return $this->length ??= mb_strlen($this->string, $this->encoding());
    }

    /**
     * Limit the length of the string to a given value
     */
    public function limit(int $length): Utility
    {
        $string = $this->string;

        if ($this->length() > $length) {
            $string = mb_substr($string, 0, $length, $this->encoding);
        }

        return static::make($string, $this->encoding);
    }

    /**
     * Get the string as an array of its lines, split on any newline sequence (\n, \r\n or \r).
     * An empty string has no lines.
     *
     * @return array<string>
     */
    public function lines(): array
    {
        if ($this->string === '') {
            return [];
        }

        return preg_split('/\R/u', (string) $this->string) ?: [(string) $this->string];
    }

    /**
     * Mask a portion of the string with a repeated character, starting at the given character index.
     * A negative index counts from the end of the string.
     */
    public function mask(string $char, int $index, ?int $length = null): Utility
    {
        $char = mb_substr($char, 0, 1, $this->encoding);

        if ($char === '') {
            return $this;
        }

        $segment = mb_substr($this->string, $index, $length, $this->encoding);

        if ($segment === '') {
            return $this;
        }

        $start = $index < 0 ? max($this->length() + $index, 0) : $index;
        $segmentLength = mb_strlen($segment, $this->encoding);

        $string = mb_substr($this->string, 0, $start, $this->encoding)
            . str_repeat($char, $segmentLength)
            . mb_substr($this->string, $start + $segmentLength, null, $this->encoding);

        return static::make($string, $this->encoding);
    }

    /**
     * Does the string match a given RegEx pattern
     *
     * @param array<mixed> $matches
     *
     * @throws InvalidArgumentException When the pattern is invalid or matching fails
     */
    public function matches(string $pattern, array &$matches = []): bool
    {
        // @ silences the compile warning; failure is reported by the exception below
        $result = @preg_match($pattern, (string) $this->string, $matches);

        if ($result === false) {
            throw new InvalidArgumentException('Invalid regex pattern or match failure: ' . preg_last_error_msg());
        }

        return $result === 1;
    }

    /**
     * Minimise string, removing all extra spaces, new lines and any unneeded html content.
     *
     * This is regex based and NOT safe for untrusted input or complex JavaScript.
     */
    public function minimise(): Utility
    {
        // remove redundant (white-space) characters
        $replace = [
            // remove tabs before and after HTML tags
            '/\>[^\S ]+/s' => '>',
            '/[^\S ]+\</s' => '<',
            // shorten multiple whitespace sequences; keep new-line characters because they matter in JS!!!
            '/([\t ])+/s' => ' ',
            // remove leading and trailing spaces
            '/^([\t ])+/m' => '',
            '/([\t ])+$/m' => '',
            // remove JS line comments (simple only);
            // do NOT remove lines containing URL (e.g. 'src="http://server.com/"')!!!
            '~//[a-zA-Z0-9 ]+$~m' => '',
            // remove empty lines (sequence of line-end and white-space characters)
            '/[\r\n]+([\t ]?[\r\n]+)+/s' => "\n",
            // remove empty lines (between HTML tags);
            // cannot remove just any line-end characters because in inline JS they can matter!
            '/\>[\r\n\t ]+\</s' => '><',
            // remove "empty" lines containing only JS's block end character;
            // join with next line (e.g. "}\n}\n</script>" --> "}}</script>"
            '/}[\r\n\t ]+/s' => '}',
            '/}[\r\n\t ]+,[\r\n\t ]+/s' => '},',
            // remove new-line after JS's function or condition start; join with next line
            '/\)[\r\n\t ]?{[\r\n\t ]+/s' => '){',
            '/,[\r\n\t ]?{[\r\n\t ]+/s' => ',{',
            // remove new-line after JS's line end (only most obvious and safe cases)
            '/\),[\r\n\t ]+/s' => '),',
            // remove quotes from HTML attributes that does not contain spaces; keep quotes around URLs!
            '~([\r\n\t ])?([a-zA-Z0-9]+)="([a-zA-Z0-9_/\\-]+)"([\r\n\t ])?~s' => '$1$2=$3$4',
            // $1 and $4 insert first white-space character found before/after attribute
            '!/\*[^*]*\*+([^/][^*]*\*+)*/!' => '',
            // Remove comments
        ];

        $string = (string) preg_replace(array_keys($replace), array_values($replace), $this->string);

        $remove = ['</option>', '</li>', '</dt>', '</dd>', '</tr>', '</th>', '</td>'];

        // remove optional ending tags (see http://www.w3.org/TR/html5/syntax.html#syntax-tag-omission )
        $string = str_ireplace($remove, '', $string);
        // remove tabs
        $string = str_replace("\t", ' ', $string);
        // remove new lines
        $string = str_replace("\n", ' ', $string);
        // remove carriage returns
        $string = str_replace("\r", ' ', $string);

        $string = trim((string) preg_replace('#[\s\t\n\r]+#', ' ', $string));

        return static::make($string, $this->encoding);
    }

    /**
     * Find all the positions of occurrences of the given needle in the string
     *
     * @return array<int>
     */
    public function occurrences(string $needle): array
    {
        $offset = 0;
        $allPositions = [];

        if ($needle === '') {
            return $allPositions;
        }

        while (($position = mb_strpos((string) $this->string, $needle, $offset, $this->encoding)) !== false) {
            $offset = $position + 1;
            $allPositions[] = $position;
        }

        return $allPositions;
    }

    /**
     * Pad the string with a value until it is the given length
     */
    public function pad(int $length, string $padding = ' '): Utility
    {
        $padLength = $length - $this->length();

        return $this->applyPadding((int) floor($padLength / 2), (int) ceil($padLength / 2), $padding);
    }

    /**
     * Pad the left the string with a value until it is the given length
     */
    public function padLeft(int $length, string $padding = ' '): Utility
    {
        return $this->applyPadding($length - $this->length(), 0, $padding);
    }

    /**
     * Pad the right the string with a value until it is the given length
     */
    public function padRight(int $length, string $padding = ' '): Utility
    {
        return $this->applyPadding(0, $length - $this->length(), $padding);
    }

    /**
     * Prepend the string with a given value
     */
    public function prepend(string|Utility $prefix): Utility
    {
        return static::make(static::make($prefix, $this->encoding) . $this->string, $this->encoding);
    }

    /**
     * Remove part of the string
     *
     * @param array<string>|string $remove
     */
    public function remove(array|string $remove): Utility
    {
        return $this->replace($remove, '');
    }

    /**
     * Remove words from the end of a string
     */
    public function removeFromEnd(string|Utility $remove): Utility
    {
        if ($this->endsWith($remove)) {
            return static::make(mb_substr($this->string, 0, -mb_strlen((string) $remove, $this->encoding), $this->encoding), $this->encoding);
        }

        return $this;
    }

    /**
     * Remove words from the start of a string
     */
    public function removeFromStart(string $remove): Utility
    {
        if ($this->beginsWith($remove)) {
            return static::make(mb_substr($this->string, mb_strlen($remove, $this->encoding), null, $this->encoding), $this->encoding);
        }

        return $this;
    }

    /**
     * Remove punctuation from the string
     */
    public function removePunctuation(): Utility
    {
        $string = (string) preg_replace('#[[:punct:]]#', '', $this->string);

        return static::make($string, $this->encoding);
    }

    /**
     * Remove repeating characters from the value
     */
    public function removeRepeating(string $repeatingValue = ' '): Utility
    {
        if ($repeatingValue === '') {
            return static::make($this->string, $this->encoding);
        }

        $string = preg_replace('/(' . preg_quote($repeatingValue, '/') . ')\1+/u', addcslashes($repeatingValue, '\\$'), $this->string) ?? $this->string;

        return static::make($string, $this->encoding);
    }

    /**
     * Remove all spaces and white space from the string
     */
    public function removeSpace(): Utility
    {
        $string = (string) preg_replace('#[[:cntrl:][:space:]]#', '', trim($this->string));

        return static::make($string, $this->encoding);
    }

    /**
     * Repeat the string by the amount of the multiplier
     */
    public function repeat(int $multiplier): Utility
    {
        $string = str_repeat($this->string, $multiplier);

        return static::make($string, $this->encoding);
    }

    /**
     * Replace occurrences in the string with a given value
     *
     * @param array<string>|string $find
     */
    public function replace(array|string $find, string $with): Utility
    {
        $replace = [];

        foreach ($this->parameters($find) as $utility) {
            if ((string) $utility->value() !== '') {
                $replace[] = preg_quote((string) $utility->value(), '/');
            }
        }

        if ($replace === []) {
            return static::make($this->string, $this->encoding);
        }

        $string = preg_replace_callback('/(' . implode('|', $replace) . ')/', static fn (): string => $with, $this->string) ?? $this->string;

        return static::make($string, $this->encoding);
    }

    /**
     * Replace the first occurrence of a value in the string
     */
    public function replaceFirst(string $search, string $replace): Utility
    {
        if ($search === '') {
            return static::make($this->string, $this->encoding);
        }

        $position = mb_strpos($this->string, $search, 0, $this->encoding);

        if ($position === false) {
            return static::make($this->string, $this->encoding);
        }

        $before = mb_substr($this->string, 0, $position, $this->encoding);
        $after = mb_substr($this->string, $position + mb_strlen($search, $this->encoding), null, $this->encoding);

        return static::make($before . $replace . $after, $this->encoding);
    }

    /**
     * Replace the last occurrence of a value in the string
     */
    public function replaceLast(string $search, string $replace): Utility
    {
        if ($search === '') {
            return static::make($this->string, $this->encoding);
        }

        $position = mb_strrpos($this->string, $search, 0, $this->encoding);

        if ($position === false) {
            return static::make($this->string, $this->encoding);
        }

        $before = mb_substr($this->string, 0, $position, $this->encoding);
        $after = mb_substr($this->string, $position + mb_strlen($search, $this->encoding), null, $this->encoding);

        return static::make($before . $replace . $after, $this->encoding);
    }

    /**
     * Replace none alpha characters in the string with the given value
     */
    public function replaceNonAlpha(string $replacement = '', bool $strict = false): Utility
    {
        $pattern = $strict ? '/[^\p{L}]/u' : '/[^\p{L} ]/u';

        $string = (string) preg_replace($pattern, $replacement, trim($this->string));

        return static::make($string, $this->encoding);
    }

    /**
     * Replace none alphanumeric characters in the string with the given value
     */
    public function replaceNonAlphanumeric(string $replacement = '', bool $strict = false): Utility
    {
        $pattern = $strict ? '/[^\p{L}\p{N}]/u' : '/[^\p{L}\p{N} ]/u';

        $string = (string) preg_replace($pattern, $replacement, trim($this->string));

        return static::make($string, $this->encoding);
    }

    /**
     * Remove none letters and numbers with a given value
     */
    public function replaceNonNumeric(string $replacement = '', bool $strict = false): Utility
    {
        $pattern = $strict ? '/[^\p{N}]/u' : '/[^\p{N} ]/u';

        $string = (string) preg_replace($pattern, $replacement, trim($this->string));

        return static::make($string, $this->encoding);
    }

    /**
     * Reverse the string
     */
    public function reverse(): Utility
    {
        $string = implode('', array_reverse(mb_str_split($this->string, 1, $this->encoding)));

        return static::make($string, $this->encoding);
    }

    /**
     * Set the strings encoding
     */
    public function setEncoding(string $encoding): static
    {
        $this->encoding = trim($encoding);
        $this->length = null;

        return $this;
    }

    /**
     * Create the substring from index specified by $start up to, but not including the index specified by $end.
     * If $end value is omitted, the rest of the string is used.
     * If $end is negative, it is computed from the end of the string.
     */
    public function slice(int $start, ?int $end = null): Utility
    {
        if ($end === null) {
            $length = $this->length();
        } elseif ($end >= 0 && $end <= $start) {
            return static::make('', $this->encoding);
        } elseif ($end < 0) {
            $length = $this->length() + $end - $start;
        } else {
            $length = $end - $start;
        }

        return $this->substring($start, $length);
    }

    /**
     * Collapse all runs of whitespace to a single space and trim the ends
     */
    public function squish(): Utility
    {
        $string = (string) preg_replace('/\s+/u', ' ', $this->string);

        return static::make(trim($string), $this->encoding);
    }

    /**
     * Create substring from the string beginning at $start with a length of $end.
     * If $end value is omitted, the rest of the string is used.
     * If $end is negative, it is computed from the end of the string.
     */
    public function substring(int $start, ?int $end = null): Utility
    {
        $length = $end ?? $this->length();

        $string = mb_substr($this->string, $start, $length, $this->encoding);

        return static::make($string, $this->encoding);
    }

    /**
     * Count the number of non-overlapping occurrences of a value in the string
     */
    public function substringCount(string $needle): int
    {
        if ($needle === '') {
            return 0;
        }

        return mb_substr_count($this->string, $needle, $this->encoding);
    }

    /**
     * Wrap the string with a value
     */
    public function surround(string|Stringable|Utility $with): Utility
    {
        $utility = static::make($with, $this->encoding);

        return static::make(implode('', [$utility, $this->string, $utility]), $this->encoding);
    }

    /**
     * Swap multiple keywords in the string using a key/value map
     *
     * @param array<string, string> $map
     */
    public function swap(array $map): Utility
    {
        if ($map === []) {
            return static::make($this->string, $this->encoding);
        }

        return static::make(strtr($this->string, $map), $this->encoding);
    }

    /**
     * Swap the case of each character in the string, turning uppercase to lowercase and vice versa
     */
    public function swapCase(): Utility
    {
        $characters = mb_str_split($this->string, 1, $this->encoding);

        $swapped = array_map(function (string $character): string {
            $upper = mb_strtoupper($character, $this->encoding);

            return $character === $upper
                ? mb_strtolower($character, $this->encoding)
                : $upper;
        }, $characters);

        return static::make(implode('', $swapped), $this->encoding);
    }

    /**
     * Sanitize a string to only contain letters
     */
    public function toAlpha(): Utility
    {
        return $this->replaceNonAlpha('', true);
    }

    /**
     * Transform the string to only contain letters and numbers
     */
    public function toAlphanumeric(): Utility
    {
        return $this->replaceNonAlphanumeric('', true);
    }

    /**
     *  Transform the value to into camelCase format
     */
    public function toCamelCase(): Utility
    {
        // separate existing joined words
        $string = (string) preg_replace('#([\p{Ll}\p{N}])(?=\p{Lu})#u', '$1 ', $this->string);

        $words = preg_split('#[\W_]#u', $string) ?: [];

        $words = array_map(fn (string $word): string => mb_ucfirst(mb_strtolower($word, $this->encoding), $this->encoding), $words);

        $string = mb_lcfirst(implode('', $words), $this->encoding);

        return static::make($string, $this->encoding);
    }

    /**
     * Transform the value to kebab-case format
     */
    public function toKebabCase(): Utility
    {
        $utility = $this->toSlug();

        return static::make(mb_strtolower($utility, $this->encoding), $this->encoding);
    }

    /**
     * Transform the value to be all lowercase
     */
    public function toLowercase(): Utility
    {
        return static::make(mb_strtolower($this->string, $this->encoding), $this->encoding);
    }

    /**
     * Sanitize a string to only contain numbers
     */
    public function toNumeric(): Utility
    {
        return $this->replaceNonNumeric('', true);
    }

    /**
     *  Transform the value to into PascalCase format
     */
    public function toPascalCase(): Utility
    {
        $string = mb_ucfirst($this->toCamelCase()->value(), $this->encoding);

        return static::make($string, $this->encoding);
    }

    /**
     * Turn the string into a sentence.
     */
    public function toSentence(): Utility
    {
        $sentences = preg_split(
            '#([^.!?;]+[.!?;"]+)#',
            (string) $this->string,
            -1,
            PREG_SPLIT_NO_EMPTY | PREG_SPLIT_DELIM_CAPTURE,
        ) ?: [];

        $sentences = array_map(fn (string $sentence): string => ctype_upper(trim($sentence)[0] ?? '') ? trim($sentence) : mb_ucfirst(trim($sentence)), $sentences);

        $string = implode(' ', $sentences);

        if (preg_match('#[\p{P}]$#', $string)) {
            return static::make($string, $this->encoding);
        }

        return (static::make($string, $this->encoding))->ensureEndsWith('.');
    }

    /**
     *  Clean a string to only have alpha numeric characters,
     *  turn spaces into a separator slug
     */
    public function toSlug(string $separator = '-'): Utility
    {
        $converted = mb_convert_encoding($this->string, 'UTF-8', $this->encoding);
        $string = is_string($converted) ? $converted : $this->string;
        $string = preg_replace('/[^\s\p{L}0-9\-' . preg_quote($separator, '/') . ']/u', '', $string) ?? $string;
        $string = htmlentities($string, ENT_QUOTES, 'UTF-8');
        $string = (string) preg_replace('#&([a-z]{1,2})(?:acute|cedil|circ|grave|lig|orn|ring|slash|th|tilde|uml);#i', '$1', $string);

        $detectedEncoding = mb_detect_encoding($string, 'UTF-8, ASCII, ISO-8859-1');
        $string = (string) iconv($detectedEncoding !== false ? $detectedEncoding : 'UTF-8', 'ASCII//TRANSLIT//IGNORE', $string);
        $string = html_entity_decode($string, ENT_QUOTES, 'UTF-8');
        $string = (string) preg_replace('#[^0-9a-z]+#i', addcslashes($separator, '\\$'), $string);
        $string = trim($string, $separator);
        $string = mb_strtolower($string, $this->encoding);

        return static::make($string, $this->encoding);
    }

    /**
     *  Same as toSlug but preserves UTF8 characters
     */
    public function toSlugUtf8(string $separator = '-'): Utility
    {
        $converted = mb_convert_encoding($this->string, 'UTF-8', $this->encoding);
        $string = is_string($converted) ? $converted : $this->string;
        $string = preg_replace('/[^\s\p{L}0-9\-' . preg_quote($separator, '/') . ']/u', '', $string) ?? $string;
        $string = (string) preg_replace('#&([a-z]{1,2})(?:acute|cedil|circ|grave|lig|orn|ring|slash|th|tilde|uml);#i', '$1', $string);
        $string = (string) preg_replace('#[\s_\-]#', addcslashes($separator, '\\$'), $string);
        $string = trim($string, $separator);
        $string = mb_strtolower($string, 'utf-8');

        return static::make($string, $this->encoding);
    }

    /**
     * Transform the value to snake_case format
     */
    public function toSnakeCase(): Utility
    {
        $string = (string) preg_replace('#\B(\p{Lu})#u', '-$1', trim($this->string));

        $string = mb_strtolower($string, $this->encoding);

        $string = (string) preg_replace('#[-_\s]+#u', '_', $string);

        return static::make($string, $this->encoding);
    }

    /**
     * Transform the value to StudlyCase format
     */
    public function toStudlyCase(): Utility
    {
        $string = implode(' ', $this->prepareForCasing($this->string));

        $string = str_replace(' ', '', mb_convert_case($string, MB_CASE_TITLE, $this->encoding));

        return static::make($string, $this->encoding);
    }

    /**
     * Transform the value to into Title Case format
     */
    public function toTitleCase(): Utility
    {
        $words = explode(' ', (string) $this->string);

        $string = mb_convert_case(implode(' ', $words), MB_CASE_TITLE, $this->encoding());

        return static::make($string, $this->encoding);
    }

    /**
     * Transform the value to be all uppercase
     */
    public function toUppercase(): Utility
    {
        return static::make(mb_strtoupper($this->string, $this->encoding), $this->encoding);
    }

    /**
     * Trim a collection of values from the string using trim
     *
     * @param array<string>|string $values
     */
    public function trim(array|string $values = " \t\n\r\0\x0B"): Utility
    {
        $parameters = $this->parameters($values);

        $string = trim($this->string, implode('', $parameters));

        return static::make($string, $this->encoding);
    }

    /**
     * Trim a collection of values from the left of the string
     *
     * @param array<string>|string $values
     */
    public function trimLeft(array|string $values = " \t\n\r\0\x0B"): Utility
    {
        $parameters = $this->parameters($values);

        $string = ltrim($this->string, implode('', $parameters));

        return static::make($string, $this->encoding);
    }

    /**
     * Trim a collection of values from the right of the string
     *
     * @param array<string>|string $values
     */
    public function trimRight(array|string $values = " \t\n\r\0\x0B"): Utility
    {
        $parameters = $this->parameters($values);

        $string = rtrim($this->string, implode('', $parameters));

        return static::make($string, $this->encoding);
    }

    /**
     * Truncate the string to a given number of characters and append an ending when it was shortened.
     * Trailing whitespace is removed before the ending is added.
     */
    public function truncate(int $limit, string $end = '...'): Utility
    {
        if ($this->length() <= max($limit, 0)) {
            return $this;
        }

        $string = rtrim(mb_substr($this->string, 0, max($limit, 0), $this->encoding));

        return static::make($string . $end, $this->encoding);
    }

    /**
     * Convert the first character of the string to uppercase
     */
    public function ucfirst(): Utility
    {
        return static::make(mb_ucfirst($this->string, $this->encoding), $this->encoding);
    }

    /**
     * Remove a wrapping value from the start and end of the string, if present.
     * When no end value is given, the start value is used for both sides.
     * Each side is only removed when the string actually starts or ends with the value.
     */
    public function unwrap(string|Stringable|Utility $before, string|Stringable|Utility|null $after = null): Utility
    {
        $start = (string) static::make($before, $this->encoding);
        $end = (string) static::make($after ?? $before, $this->encoding);

        $string = $this->string;

        if ($start !== '' && str_starts_with($string, $start)) {
            $string = mb_substr($string, mb_strlen($start, $this->encoding), null, $this->encoding);
        }

        if ($end !== '' && $string !== '' && str_ends_with($string, $end)) {
            $string = mb_substr($string, 0, -mb_strlen($end, $this->encoding), $this->encoding);
        }

        return static::make($string, $this->encoding);
    }

    /**
     * Return the value when casting to string
     */
    public function value(): string|Stringable
    {
        return $this->string;
    }

    /**
     * Count the number of words in the string
     */
    public function wordCount(): int
    {
        return (int) preg_match_all('/\S+/u', $this->string);
    }

    /**
     * Limit the string to a given number of words and append an ending when it was shortened.
     * A limit of zero or less returns an empty string.
     */
    public function words(int $words = 100, string $end = '...'): Utility
    {
        if ($words <= 0) {
            return static::make('', $this->encoding);
        }

        preg_match('/^\s*+(?:\S++\s*+){1,' . $words . '}/u', (string) $this->string, $matches);

        if (!isset($matches[0]) || mb_strlen((string) $this->string, $this->encoding) === mb_strlen($matches[0], $this->encoding)) {
            return $this;
        }

        return static::make(rtrim($matches[0]) . $end, $this->encoding);
    }

    /**
     * Wrap the string with a value at the start and, optionally, a different value at the end.
     * When no end value is given, the start value is used on both sides.
     */
    public function wrap(string|Stringable|Utility $before, string|Stringable|Utility|null $after = null): Utility
    {
        $start = static::make($before, $this->encoding);
        $end = static::make($after ?? $before, $this->encoding);

        return static::make(implode('', [$start, $this->string, $end]), $this->encoding);
    }

    /**
     * Adds the specified amount of left and right padding to the given string.
     * The default character used is a space.
     */
    protected function applyPadding(int $left = 0, int $right = 0, string $padding = ' '): Utility
    {
        $length = mb_strlen($padding, $this->encoding);

        $stringLength = $this->length();

        $paddedLength = $stringLength + $left + $right;
        if ($length === 0) {
            return $this;
        }

        if ($paddedLength <= $stringLength) {
            return $this;
        }

        $leftPadding = mb_substr(str_repeat($padding, (int) ceil($left / $length)), 0, $left, $this->encoding);

        $rightPadding = mb_substr(str_repeat($padding, (int) ceil($right / $length)), 0, $right, $this->encoding);

        $string = $leftPadding . $this->string . $rightPadding;

        return static::make($string, $this->encoding);
    }

    /**
     * The intl transliterator used by ascii(), or null when intl is not installed
     */
    protected function transliterator(): ?Transliterator
    {
        return class_exists(Transliterator::class) ? Transliterator::create('Any-Latin; Latin-ASCII') : null;
    }

    /**
     * The string from the given character offset, skipping mb_substr when there is nothing to cut
     */
    private function haystack(int $offset): string
    {
        return $offset === 0 ? (string) $this->string : mb_substr($this->string, $offset, null, $this->encoding);
    }

    /**
     * Transform user input into a collection of Utility
     *
     * @param array<string>|string|Utility $parameters
     * @return array<Utility>
     */
    private function parameters(array|string|Utility $parameters): array
    {
        $values = (is_array($parameters)) ? $parameters : [(string) $parameters];

        return array_map(fn (string|Stringable|Utility $value): Utility => self::make($value, $this->encoding), $values);
    }

    /**
     * Clean up and chunk a string ready for use in casing the string value
     *
     * @return array<string>
     */
    private function prepareForCasing(string $string): array
    {
        $string = str_replace(['.', '_', '-'], ' ', $string);

        // split on capital letters
        $string = implode(' ', preg_split('#(?<=\w)(?=\p{Lu})#u', $string) ?: []);

        // explode on numbers
        $parts = preg_split('#(,?\s+)|((?<=\p{L})(?=\d))|((?<=\d)(?=\p{L}))#u', $string) ?: [];

        // return only words
        return array_values(array_filter($parts, fn (string $value): bool => $value !== '' && $value !== '0'));
    }
}
