import { Fragment } from "react";

export function TitleLines({ lines }: { lines: string[] }) {
  return lines.map((line, index) => (
    <Fragment key={index}>
      {index > 0 && (
        <>
          {" "}
          <br className="hidden sm:block" />
        </>
      )}
      {line}
    </Fragment>
  ));
}
