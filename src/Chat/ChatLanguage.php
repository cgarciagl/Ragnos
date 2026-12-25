<?php

declare(strict_types=1);

namespace Ragnos\Chat;

/**
 * En qué idioma está una pregunta, por sus palabras más comunes. Un modelo
 * pequeño contesta en el idioma de las instrucciones si no se le dice cuál usar.
 */
final class ChatLanguage
{
    private const WORDS = [
        'es' => 'el los las del y con por para que qué cuál cuáles cuánto cuánta cuántos cuántas quién dónde cuándo cómo hay hubo son es fue cada más muéstrame dame lista en una este esta año mes',
        'en' => 'the of and with for what which who where when how many much are is was were did does there each most show me list all in by this year month',
        'pt' => 'o os as do da dos das na nos nas e com por para que qual quais quanto quanta quantos quantas quem onde quando como há houve são é foi foram cada mais mostre em uma este esta ano mês',
        'fr' => 'le les des du et avec par pour que quel quelle quels quelles combien qui où quand comment sont est était chaque plus montre liste en une ce cette année mois y il au aux dans',
        'de' => 'der die das den dem und mit für was welche welcher welches wer wo wann wie viele viel ist sind war gibt es jeder jedes pro am meisten zeige liste in im ein eine dieses jahr monat hat haben',
        'it' => 'il gli dei della delle e con per che quale quali quanto quanta quanti quante chi dove quando come sono è stato ogni più mostra elenco in una questo questa anno mese ci di',
    ];

    private const ANSWER = [
        'es' => 'Responde en español.',
        'en' => 'Answer in English.',
        'pt' => 'Responda em português.',
        'fr' => 'Réponds en français.',
        'de' => 'Antworte auf Deutsch.',
        'it' => 'Rispondi in italiano.',
    ];

    /** @return string|null null = no está claro */
    public static function of(string $question): ?string
    {
        $words = preg_split('/[^\p{L}]+/u', mb_strtolower($question), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $score = [];
        foreach (self::WORDS as $language => $common) {
            $score[$language] = count(array_intersect($words, explode(' ', $common)));
        }
        arsort($score);
        [$first, $second] = array_slice(array_values($score), 0, 2);

        return $first > $second ? array_key_first($score) : null;
    }

    /** La indicación que acompaña a la pregunta. */
    public static function instruction(string $question): string
    {
        $language = self::of($question);

        return $language !== null ? self::ANSWER[$language] : lang('Chat.answer_language');
    }
}
