<?php
/** Validation of AI-drafted questions: nothing malformed may reach the instructor. */
final class AiQuizTest extends DbTestCase {
    public function testValidMcqIsNormalisedToZeroBasedAnswer(): void {
        $c = ai_clean_question(['type' => 'mcq', 'question' => 'Q?', 'options' => ['a', 'b', 'c'], 'answer' => 2]);
        $this->assertSame('1', $c['answer']); $this->assertSame(['a', 'b', 'c'], json_decode($c['options'], true));
    }
    public function testMcqNeedsTwoToSixOptionsAndAnswerInRange(): void {
        $this->assertNull(ai_clean_question(['type' => 'mcq', 'question' => 'Q', 'options' => ['a'], 'answer' => 1]));
        $this->assertNull(ai_clean_question(['type' => 'mcq', 'question' => 'Q', 'options' => ['a', 'b'], 'answer' => 3]));
        $this->assertNull(ai_clean_question(['type' => 'mcq', 'question' => 'Q', 'options' => ['a', 'b'], 'answer' => 0]));
        $this->assertNull(ai_clean_question(['type' => 'mcq', 'question' => 'Q', 'options' => range(1, 7), 'answer' => 1]));
    }
    public function testTrueFalseAcceptsBooleansAndStrings(): void {
        $this->assertSame('true', ai_clean_question(['type' => 'tf', 'question' => 'Q', 'answer' => true])['answer']);
        $this->assertSame('false', ai_clean_question(['type' => 'tf', 'question' => 'Q', 'answer' => 'False'])['answer']);
        $this->assertNull(ai_clean_question(['type' => 'tf', 'question' => 'Q', 'answer' => 'maybe']));
    }
    public function testShortAnswerNeedsAnAnswerAndQuestionText(): void {
        $this->assertNotNull(ai_clean_question(['type' => 'short', 'question' => 'Q', 'answer' => 'p']));
        $this->assertNull(ai_clean_question(['type' => 'short', 'question' => 'Q', 'answer' => '']));
        $this->assertNull(ai_clean_question(['type' => 'short', 'question' => '  ', 'answer' => 'p']));
        $this->assertNull(ai_clean_question(['type' => 'essay', 'question' => 'Q', 'answer' => 'p']));
        $this->assertNull(ai_clean_question('nonsense'));
    }
    public function testJsonIsExtractedFromFencedOrChattyReplies(): void {
        $this->assertSame(['questions' => []], ai_extract_json("```json\n{\"questions\":[]}\n```"));
        $this->assertSame(['questions' => []], ai_extract_json("Here you go: {\"questions\":[]} Enjoy"));
        $this->assertNull(ai_extract_json('no json here'));
    }
    public function testDraftingIsRefusedWithoutKeyOrWithTooLittleText(): void {
        $r = ai_draft_questions(str_repeat('word ', 40), 3, ['mcq']);
        $this->assertFalse($r['ok']);
    }
}
