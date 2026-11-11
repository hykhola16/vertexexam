package `in`.vertexexam.app.ui

fun main() {
    for((kind,prefix) in listOf(
        SessionKind.MOCK to "attempts/42",
        SessionKind.PRACTICE to "student/practice/sessions/42",
        SessionKind.RECOVERY to "student/recovery/sessions/42"
    )) {
        check(SessionWirePolicy.base(kind,42)==prefix)
        check(SessionWirePolicy.question(kind,42,2)=="$prefix/questions/2")
        check(SessionWirePolicy.response(kind,42,2)=="$prefix/responses/2")
        check(SessionWirePolicy.review(kind,42,2)=="$prefix/review/2")
        check(SessionWirePolicy.media(kind,42,2,9)=="$prefix/questions/2/media/9")
        check(SessionWirePolicy.reviewMedia(kind,42,2,9)==
            if(kind==SessionKind.MOCK)"$prefix/review/2/media/9"
            else "$prefix/questions/2/media/9")
        check(SessionWirePolicy.result(kind,42)=="$prefix/result")
        check(SessionWirePolicy.submit(kind,42)=="$prefix/submit")
    }
    check(SessionWirePolicy.nextSequence(0,0)==1)
    check(SessionWirePolicy.nextSequence(11,5)==12)
    check(SessionWirePolicy.nextSequence(4,9)==10)
    check(SessionWirePolicy.explicitSkip("decline_to_attempt","E"))
    check(!SessionWirePolicy.explicitSkip("answer","E"))
    check(!SessionWirePolicy.explicitSkip("decline_to_attempt","D"))
    check(SessionWirePolicy.canSubmit("active",false))
    check(!SessionWirePolicy.canSubmit("active",true))
    check(!SessionWirePolicy.canSubmit("submitted",false))
    check(runCatching{SessionWirePolicy.base(SessionKind.MOCK,0)}.isFailure)
    check(runCatching{SessionWirePolicy.response(SessionKind.MOCK,1,0)}.isFailure)
    println("PASS: 3 session types × 8 relative paths, revision/sequence, explicit-skip role and submit gating")
}
